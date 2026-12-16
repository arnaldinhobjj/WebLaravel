<?php

namespace App\Models;

use Database\Factories\IncidentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A safety, security or environmental incident (or near miss): reported
 * by anyone, investigated and closed by people who may edit incidents.
 */
#[Fillable(['title', 'type', 'severity', 'status', 'location', 'occurred_at', 'description', 'outcome', 'reported_by_id', 'owner_id', 'closed_at', 'building_id', 'root_cause_analysis'])]
class Incident extends Model
{
    /** @use HasFactory<IncidentFactory> */
    use HasFactory;

    public const TYPES = [
        'injury' => 'Injury',
        'near_miss' => 'Near miss',
        'security' => 'Security',
        'environmental' => 'Environmental',
        'property_damage' => 'Property damage',
        'fire' => 'Fire',
        'other' => 'Other',
    ];

    public const SEVERITIES = ['low' => 'Low', 'medium' => 'Medium', 'high' => 'High', 'critical' => 'Critical'];

    /** The fishbone's branches: where a contributing factor came from. */
    public const FISHBONE = [
        'people' => 'People',
        'methods' => 'Methods and procedures',
        'equipment' => 'Equipment',
        'materials' => 'Materials',
        'environment' => 'Environment',
        'management' => 'Management and supervision',
    ];

    /** How many "why?" steps the 5 whys has. */
    public const WHYS = 5;

    public const STATUSES = ['open' => 'Open', 'investigating' => 'Investigating', 'closed' => 'Closed'];

    /** The list's tabs. */
    public const TABS = ['active' => 'Open', 'closed' => 'Closed', 'all' => 'All'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reported_by_id' => 'integer',
            'owner_id' => 'integer',
            'building_id' => 'integer',
            'occurred_at' => 'datetime',
            'closed_at' => 'datetime',
            'root_cause_analysis' => 'array',
        ];
    }

    /**
     * The root-cause analysis with every part present, empty where not filled in.
     *
     * @return array{whys: list<string>, fishbone: array<string, string>, root_cause: string}
     */
    public function rootCause(): array
    {
        $saved = $this->root_cause_analysis ?? [];

        return [
            'whys' => array_map(fn (int $step): string => (string) ($saved['whys'][$step] ?? ''), range(0, self::WHYS - 1)),
            'fishbone' => collect(self::FISHBONE)->map(fn (string $label, string $branch): string => (string) ($saved['fishbone'][$branch] ?? ''))->all(),
            'root_cause' => (string) ($saved['root_cause'] ?? ''),
        ];
    }

    public function hasRootCause(): bool
    {
        $analysis = $this->rootCause();

        return $analysis['root_cause'] !== '' || array_filter($analysis['whys']) !== [] || array_filter($analysis['fishbone']) !== [];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<IncidentNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(IncidentNote::class)->oldest('id');
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function severityLabel(): string
    {
        return self::SEVERITIES[$this->severity] ?? ucfirst((string) $this->severity);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /**
     * Whether this person may open the incident: they reported it, they
     * investigate it, or they may see every incident.
     */
    public function isVisibleTo(User $person): bool
    {
        return $person->hasPermission('incidents.view_all') || $this->reported_by_id === $person->id || $this->owner_id === $person->id;
    }

    /**
     * @param  Builder<Incident>  $query
     */
    public function scopeVisibleTo(Builder $query, User $person): void
    {
        if (! $person->hasPermission('incidents.view_all')) {
            $query->where(fn (Builder $mine) => $mine->where('reported_by_id', $person->id)->orWhere('owner_id', $person->id));
        }
    }

    /**
     * @param  Builder<Incident>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'closed' => $query->where('status', 'closed'),
            'all' => null,
            default => $query->where('status', '!=', 'closed'),
        };
    }

    /**
     * Applies changes and writes them on the timeline as one entry per field.
     *
     * @param  array<string, mixed>  $changes
     * @return list<string> what changed, in words
     */
    public function applyChanges(array $changes, User $actor): array
    {
        $said = [];
        $names = fn (?int $id): string => $id === null ? 'nobody' : (User::find($id)?->name ?? 'someone');

        foreach ($changes as $field => $value) {
            $old = $this->{$field};
            if ($field === 'owner_id') {
                $value = $value === null || $value === '' ? null : (int) $value;
            }
            if ($old === $value) {
                continue;
            }

            $said[] = match ($field) {
                'status' => 'changed the status from '.(self::STATUSES[$old] ?? $old).' to '.(self::STATUSES[$value] ?? $value),
                'severity' => 'changed the severity from '.(self::SEVERITIES[$old] ?? $old).' to '.(self::SEVERITIES[$value] ?? $value),
                'owner_id' => $value === null ? 'removed the investigator ('.$names($old).')' : 'made '.$names($value).' the investigator',
                default => "changed the {$field}",
            };
            $this->{$field} = $value;
        }

        if ($said === []) {
            return [];
        }

        if ($this->isDirty('status')) {
            $this->closed_at = $this->status === 'closed' ? now() : null;
        }
        $this->save();

        foreach ($said as $change) {
            $this->notes()->create(['user_id' => $actor->id, 'change' => $change]);
        }

        return $said;
    }

    /**
     * @return HasMany<CorrectiveAction, $this>
     */
    public function correctiveActions(): HasMany
    {
        return $this->hasMany(CorrectiveAction::class)->orderByRaw('done_at is not null')->orderBy('due_on');
    }
}
