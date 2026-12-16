<?php

namespace App\Support;

use App\Models\AccessCredential;
use App\Models\ActionRun;
use App\Models\AiConnection;
use App\Models\AiSetting;
use App\Models\AiToken;
use App\Models\AiTokenCall;
use App\Models\AnnouncementRead;
use App\Models\ApiToken;
use App\Models\AppSetting;
use App\Models\BellNotification;
use App\Models\DeletedRecord;
use App\Models\FileVersion;
use App\Models\Folder;
use App\Models\FolderAccess;
use App\Models\HealthSurveillanceCheck;
use App\Models\HealthSurveillanceEnrolment;
use App\Models\InterestConfirmation;
use App\Models\KbArticleVote;
use App\Models\PolicyAcknowledgement;
use App\Models\SentEmail;
use App\Models\SentReminder;
use App\Models\StoredFile;
use App\Models\TicketFollower;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WhistleblowingMessage;
use App\Models\WhistleblowingReport;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The recycle bin. When a record is deleted, a copy of its row is kept,
 * with the rows the database deletes along with it (ON DELETE CASCADE) and
 * the links it clears (ON DELETE SET NULL), so all of it can be put back.
 */
class RecycleBin
{
    /**
     * Never kept: secrets that were revoked on purpose, confidential
     * records, files (they have their own trash), and housekeeping rows.
     *
     * @var list<class-string<Model>>
     */
    public const NOT_KEPT = [
        DeletedRecord::class, User::class,
        ApiToken::class, AiToken::class, AiTokenCall::class, AiConnection::class, AccessCredential::class, Webhook::class,
        WhistleblowingReport::class, WhistleblowingMessage::class, HealthSurveillanceEnrolment::class, HealthSurveillanceCheck::class,
        StoredFile::class, FileVersion::class, Folder::class, FolderAccess::class,
        AppSetting::class, AiSetting::class, ActionRun::class, BellNotification::class, SentEmail::class, SentReminder::class,
        AnnouncementRead::class, KbArticleVote::class, PolicyAcknowledgement::class, InterestConfirmation::class, TicketFollower::class,
    ];

    /** Most rows copied along with one record; past it the copy is partial. */
    public const MAX_ROWS = 5000;

    /**
     * Copies taken while a record is being deleted, by object id, kept
     * until the delete has gone through.
     *
     * @var array<int, array{snapshot: array<string, mixed>, complete: bool}>
     */
    private static array $pending = [];

    /**
     * Per connection: for each table, the foreign keys pointing at it.
     *
     * @var array<string, array<string, list<array{table: string, column: string, references: string, on_delete: string}>>>
     */
    private static array $foreignKeys = [];

    public static function keeps(Model $model): bool
    {
        return ! in_array($model::class, self::NOT_KEPT, true) && ! is_array($model->getKey()) && $model->getKey() !== null;
    }

    /** Before the delete: copy the row and everything the database will delete with it. */
    public static function deleting(Model $model): void
    {
        if (! self::keeps($model)) {
            return;
        }

        try {
            $connection = $model->getConnection();
            $count = 0;
            $tables = [];
            $relinks = [];
            $parent = (array) $connection->table($model->getTable())->where($model->getKeyName(), $model->getKey())->first();
            if ($parent === []) {
                return;
            }
            $tables[] = ['table' => $model->getTable(), 'rows' => [$parent]];
            try {
                $complete = self::collectChildren($connection, $model->getTable(), $model->getKeyName(), $parent, $tables, $relinks, $count, 0);
            } catch (Throwable $exception) {
                // The record itself can still come back, without what went with it.
                Log::warning('Recycle bin could not copy the rows deleted with a record', ['model' => $model::class, 'error' => $exception->getMessage()]);
                [$tables, $relinks, $complete] = [[$tables[0]], [], false];
            }

            self::$pending[spl_object_id($model)] = [
                'snapshot' => ['connection' => $connection->getName(), 'tables' => $tables, 'relinks' => $relinks],
                'complete' => $complete,
            ];
        } catch (Throwable $exception) {
            Log::warning('Recycle bin could not copy a deleted record', ['model' => $model::class, 'key' => $model->getKey(), 'error' => $exception->getMessage()]);
        }
    }

    /** After the delete went through: keep the copy. */
    public static function deleted(Model $model): void
    {
        $pending = self::$pending[spl_object_id($model)] ?? null;
        unset(self::$pending[spl_object_id($model)]);
        if ($pending === null) {
            return;
        }

        DeletedRecord::create([
            'model' => $model::class,
            'record_key' => (string) $model->getKey(),
            'label' => mb_substr(self::labelFor($model), 0, 200),
            'snapshot' => $pending['snapshot'],
            'is_complete' => $pending['complete'],
            'deleted_by_id' => Auth::id(),
        ]);
    }

    /**
     * Puts a deleted record back, with its own rows and links, exactly as
     * they were. Returns null when done, or why it couldn't be.
     */
    public static function restore(DeletedRecord $record): ?string
    {
        $snapshot = $record->snapshot;
        $connection = app('db')->connection($snapshot['connection']);
        $first = $snapshot['tables'][0];
        $model = new $record->model;

        if ($connection->table($first['table'])->where($model->getKeyName(), $record->record_key)->exists()) {
            return 'A record with the same number already exists, so this one can’t be put back.';
        }

        try {
            $connection->transaction(function () use ($connection, $snapshot): void {
                foreach ($snapshot['tables'] as $group) {
                    foreach (array_chunk($group['rows'], 200) as $rows) {
                        $connection->table($group['table'])->insert($rows);
                    }
                }
                foreach ($snapshot['relinks'] as $link) {
                    $connection->table($link['table'])->whereIn('id', $link['ids'])->whereNull($link['column'])->update([$link['column'] => $link['value']]);
                }
            });
        } catch (Throwable $exception) {
            Log::warning('Recycle bin could not restore a record', ['id' => $record->id, 'error' => $exception->getMessage()]);

            return 'It can’t be put back because something it belongs to has since been deleted.';
        }

        $record->delete();

        return null;
    }

    /**
     * Rows that point at this row and go with it, and links that are
     * cleared, a few levels down. Returns false if it stopped at MAX_ROWS.
     *
     * @param  array<string, mixed>  $row
     * @param  list<array{table: string, rows: list<array<string, mixed>>}>  $tables
     * @param  list<array{table: string, column: string, value: mixed, ids: list<mixed>}>  $relinks
     */
    private static function collectChildren(Connection $connection, string $table, string $keyName, array $row, array &$tables, array &$relinks, int &$count, int $depth): bool
    {
        if ($depth >= 4) {
            return true;
        }

        foreach (self::foreignKeysTo($connection, $table) as $key) {
            $value = $row[$key['references']] ?? null;
            if ($value === null) {
                continue;
            }
            $query = $connection->table($key['table'])->where($key['column'], $value);

            if ($key['on_delete'] === 'set null') {
                if (Schema::connection($connection->getName())->hasColumn($key['table'], 'id')) {
                    $ids = $query->limit(self::MAX_ROWS)->pluck('id')->all();
                    if ($ids !== []) {
                        $relinks[] = ['table' => $key['table'], 'column' => $key['column'], 'value' => $value, 'ids' => $ids];
                    }
                }

                continue;
            }
            if ($key['on_delete'] !== 'cascade') {
                continue;
            }

            $children = $query->limit(self::MAX_ROWS - $count + 1)->get()->map(fn (object $child): array => (array) $child)->all();
            if ($children === []) {
                continue;
            }
            $count += count($children);
            if ($count > self::MAX_ROWS) {
                return false;
            }
            $tables[] = ['table' => $key['table'], 'rows' => $children];

            foreach ($children as $child) {
                if (isset($child['id']) && ! self::collectChildren($connection, $key['table'], 'id', $child, $tables, $relinks, $count, $depth + 1)) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return list<array{table: string, column: string, references: string, on_delete: string}>
     */
    private static function foreignKeysTo(Connection $connection, string $table): array
    {
        $name = $connection->getName();
        // Reading every table's keys is slow, so it's cached until the next migration.
        self::$foreignKeys[$name] ??= Cache::remember('recycle-bin:foreign-keys:'.$name.':'.DB::table('migrations')->max('id'), now()->addDay(), function () use ($name): array {
            $map = [];
            $schema = Schema::connection($name);
            foreach ($schema->getTableListing(schemaQualified: false) as $child) {
                foreach ($schema->getForeignKeys($child) as $key) {
                    if (count($key['columns']) === 1 && count($key['foreign_columns']) === 1) {
                        $map[strtolower($key['foreign_table'])][] = [
                            'table' => $child,
                            'column' => $key['columns'][0],
                            'references' => $key['foreign_columns'][0],
                            'on_delete' => strtolower((string) $key['on_delete']),
                        ];
                    }
                }
            }

            return $map;
        });

        return self::$foreignKeys[$name][strtolower($table)] ?? [];
    }

    private static function labelFor(Model $model): string
    {
        $attributes = $model->getAttributes();
        foreach (['title', 'name', 'subject', 'reference', 'label', 'code', 'registration', 'number'] as $attribute) {
            $value = $attributes[$attribute] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '#'.$model->getKey();
    }
}
