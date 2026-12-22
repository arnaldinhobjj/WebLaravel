<?php

namespace App\Support;

use App\Models;
use App\Models\DeletedRecord;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;
use WeakMap;

/**
 * The recycle bin. When a record is deleted, a copy of its row is kept,
 * with the rows the database deletes along with it (ON DELETE CASCADE) and
 * the links it clears (ON DELETE SET NULL), so all of it can be put back.
 * Only Fort Vale's own records are kept, never a package's (passkeys).
 */
class RecycleBin
{
    /**
     * Never kept: secrets that were revoked on purpose, private and
     * confidential records, files (they have their own trash), and
     * housekeeping rows.
     *
     * @var list<class-string<Model>>
     */
    public const NOT_KEPT = [
        DeletedRecord::class, Models\User::class,
        // Access: putting these back would hand back permissions or a revoked link.
        Models\Tag::class, Models\Department::class, Models\IncidentReportPoint::class,
        // Secrets and sign-in.
        Models\ApiToken::class, Models\AiToken::class, Models\AiTokenCall::class, Models\AiConnection::class, Models\AccessCredential::class, Models\Webhook::class, Models\WebhookRetry::class,
        // Private to one person, or confidential.
        Models\AiConversation::class, Models\AiMessage::class, Models\AiTask::class,
        Models\WhistleblowingReport::class, Models\WhistleblowingMessage::class,
        Models\HealthSurveillanceEnrolment::class, Models\HealthSurveillanceCheck::class, Models\FirstAidTreatment::class,
        Models\ExitInterview::class, Models\ReturnToWorkInterview::class, Models\OneToOne::class, Models\Probation::class, Models\ProbationReview::class,
        Models\InterestDeclaration::class, Models\InterestConfirmation::class, Models\DataBreach::class, Models\DataRequest::class,
        Models\RightToWorkCheck::class, Models\DrivingLicenceCheck::class, Models\EmergencyContact::class, Models\PulseSubmission::class, Models\PulseAnswer::class,
        Models\EvacuationPlan::class, Models\DseAssessment::class,
        // Files have their own trash.
        Models\StoredFile::class, Models\FileVersion::class, Models\Folder::class, Models\FolderAccess::class,
        // Housekeeping.
        Models\AppSetting::class, Models\AiSetting::class, Models\ActionRun::class, Models\BellNotification::class, Models\SentEmail::class, Models\SentReminder::class,
        Models\AnnouncementRead::class, Models\KbArticleVote::class, Models\PolicyAcknowledgement::class, Models\TicketFollower::class,
    ];

    /**
     * Tables that are never copied, even as rows deleted along with a kept
     * record: those of NOT_KEPT and the tables linking people to access.
     */
    private const NOT_KEPT_TABLES = ['tag_user', 'department_tag', 'sessions', 'password_reset_tokens'];

    /** @var array<string, true>|null */
    private static ?array $notKeptTables = null;

    /** Most rows copied along with one record; past it the copy is partial. */
    public const MAX_ROWS = 5000;

    /**
     * Copies taken while a record is being deleted, kept until the delete
     * has gone through. Weak, so a delete that fails leaves nothing behind.
     *
     * @var WeakMap<Model, array{snapshot: array<string, mixed>, complete: bool}>|null
     */
    private static ?WeakMap $pending = null;

    /**
     * Per connection: for each table, the foreign keys pointing at it, and
     * the tables that have an "id" column.
     *
     * @var array<string, array{keys: array<string, list<array{table: string, column: string, references: string, on_delete: string}>>, with_id: array<string, true>}>
     */
    private static array $schema = [];

    public static function keeps(Model $model): bool
    {
        return str_starts_with($model::class, 'App\\Models\\')
            && ! in_array($model::class, self::NOT_KEPT, true)
            && is_scalar($model->getKey());
    }

    /** Before the delete: copy the row and everything the database will delete with it. */
    public static function deleting(Model $model): void
    {
        if (! self::keeps($model)) {
            return;
        }

        try {
            $connection = $model->getConnection();
            $parent = (array) $connection->table($model->getTable())->where($model->getKeyName(), $model->getKey())->first();
            if ($parent === []) {
                return;
            }

            $tables = [['table' => $model->getTable(), 'rows' => [$parent]]];
            $relinks = [];
            try {
                $complete = self::collectChildren($connection, $model->getTable(), [$parent], $tables, $relinks);
            } catch (Throwable $exception) {
                // The record itself can still come back, without what went with it.
                Log::warning('Recycle bin could not copy the rows deleted with a record', ['model' => $model::class, 'error' => $exception->getMessage()]);
                [$tables, $relinks, $complete] = [[$tables[0]], [], false];
            }

            self::$pending ??= new WeakMap;
            self::$pending[$model] = [
                'snapshot' => ['connection' => $connection->getName(), 'tables' => $tables, 'relinks' => $relinks],
                'complete' => $complete,
            ];
        } catch (Throwable $exception) {
            Log::warning('Recycle bin could not copy a deleted record', ['model' => $model::class, 'key' => $model->getKey(), 'error' => $exception->getMessage()]);
        }
    }

    /** After the delete went through: keep the copy. A failure here never undoes the delete. */
    public static function deleted(Model $model): void
    {
        $pending = self::$pending[$model] ?? null;
        if ($pending === null || ! self::keeps($model)) {
            return;
        }
        unset(self::$pending[$model]);

        $entry = [
            'model' => $model::class,
            'record_key' => (string) $model->getKey(),
            'label' => mb_substr(self::labelFor($model), 0, 200),
            'snapshot' => $pending['snapshot'],
            'is_complete' => $pending['complete'],
            'deleted_by_id' => Auth::id(),
        ];

        // Only once the delete is committed on the record's own connection: a rolled-back delete leaves no entry.
        $model->getConnection()->afterCommit(function () use ($entry, $model): void {
            try {
                DeletedRecord::create($entry);
            } catch (Throwable $exception) {
                Log::warning('Recycle bin could not keep a deleted record', ['model' => $model::class, 'key' => $model->getKey(), 'error' => $exception->getMessage()]);
            }
        });
    }

    /**
     * Puts a deleted record back, with its own rows and links, exactly as
     * they were. Returns null when done, or why it couldn't be.
     */
    public static function restore(DeletedRecord $record): ?string
    {
        $snapshot = $record->snapshot;
        $connection = DB::connection($snapshot['connection']);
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

            return 'It can’t be put back: something it belongs to, such as its building or supplier, may have been deleted since, or one of its rows was added again.';
        }

        // Its copy has served its purpose; what was filled in for it stays with the record.
        $record->deleteQuietly();

        return null;
    }

    /**
     * Rows that point at these rows and go with them, level by level, and
     * links that are cleared. A row reached twice is copied once. Returns
     * false if it stopped at MAX_ROWS.
     *
     * @param  list<array<string, mixed>>  $parents
     * @param  list<array{table: string, rows: list<array<string, mixed>>}>  $tables
     * @param  list<array{table: string, column: string, value: mixed, ids: list<mixed>}>  $relinks
     */
    private static function collectChildren(Connection $connection, string $table, array $parents, array &$tables, array &$relinks): bool
    {
        $schema = self::schemaOf($connection);
        $complete = true;
        $seen = [];
        $count = 0;
        $level = [[$table, $parents]];

        for ($depth = 0; $depth < 4 && $level !== []; $depth++) {
            $next = [];
            foreach ($level as [$parentTable, $rows]) {
                foreach ($schema['keys'][strtolower($parentTable)] ?? [] as $key) {
                    $values = array_values(array_unique(array_filter(array_column($rows, $key['references']), fn (mixed $value): bool => $value !== null)));
                    if ($values === [] || ! in_array($key['on_delete'], ['cascade', 'set null'], true)) {
                        continue;
                    }
                    if ($key['on_delete'] === 'cascade' && self::isNotKeptTable($key['table'])) {
                        // Confidential or access rows never go in the bin, so this copy can only be partial.
                        $complete = false;

                        continue;
                    }
                    $hasId = isset($schema['with_id'][strtolower($key['table'])]);

                    foreach (array_chunk($values, 500) as $chunk) {
                        if ($key['on_delete'] === 'set null') {
                            if ($hasId) {
                                foreach ($connection->table($key['table'])->whereIn($key['column'], $chunk)->limit(self::MAX_ROWS)->get(['id', $key['column']]) as $link) {
                                    $relinks[] = ['table' => $key['table'], 'column' => $key['column'], 'value' => $link->{$key['column']}, 'ids' => [$link->id]];
                                }
                            }

                            continue;
                        }

                        $children = [];
                        $query = $connection->table($key['table'])->whereIn($key['column'], $chunk)->limit(self::MAX_ROWS - $count + 1);
                        // Oldest first, so a row comes back before rows that point at it.
                        foreach (($hasId ? $query->orderBy('id') : $query)->get() as $child) {
                            $child = (array) $child;
                            $identity = $key['table'].':'.($hasId ? $child['id'] : json_encode($child));
                            if (! isset($seen[$identity])) {
                                $seen[$identity] = true;
                                $children[] = $child;
                            }
                        }
                        $count += count($children);
                        if ($count > self::MAX_ROWS) {
                            return false;
                        }
                        if ($children !== []) {
                            $tables[] = ['table' => $key['table'], 'rows' => $children];
                            $next[] = [$key['table'], $children];
                        }
                    }
                }
            }
            $level = $next;
        }

        return $complete;
    }

    private static function isNotKeptTable(string $table): bool
    {
        self::$notKeptTables ??= array_fill_keys([
            ...self::NOT_KEPT_TABLES,
            ...array_map(fn (string $model): string => strtolower((new $model)->getTable()), self::NOT_KEPT),
        ], true);

        return isset(self::$notKeptTables[strtolower($table)]);
    }

    /**
     * Reading every table's keys is slow, so it's cached until the next migration.
     *
     * @return array{keys: array<string, list<array{table: string, column: string, references: string, on_delete: string}>>, with_id: array<string, true>}
     */
    private static function schemaOf(Connection $connection): array
    {
        $name = $connection->getName();

        return self::$schema[$name] ??= Cache::rememberForever('recycle-bin:schema:'.$name.':'.DB::table('migrations')->max('id'), function () use ($name): array {
            $keys = [];
            $withId = [];
            $schema = Schema::connection($name);
            foreach ($schema->getTableListing(schemaQualified: false) as $table) {
                if ($schema->hasColumn($table, 'id')) {
                    $withId[strtolower($table)] = true;
                }
                foreach ($schema->getForeignKeys($table) as $key) {
                    if (count($key['columns']) === 1 && count($key['foreign_columns']) === 1) {
                        $keys[strtolower($key['foreign_table'])][] = [
                            'table' => $table,
                            'column' => $key['columns'][0],
                            'references' => $key['foreign_columns'][0],
                            'on_delete' => strtolower((string) $key['on_delete']),
                        ];
                    }
                }
            }

            return ['keys' => $keys, 'with_id' => $withId];
        });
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
