<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate or service report for a building: gas safety, electrical
 * installation, fire alarm service and so on. The newest of each kind for
 * a building is the one in force; older ones are kept as history.
 */
#[Fillable(['building_id', 'kind', 'reference', 'issued_on', 'expires_on', 'issued_by', 'satisfactory', 'notes', 'user_id'])]
class BuildingCertificate extends Model
{
    /**
     * Each kind and how long it normally lasts.
     *
     * @var array<string, array{label: string, months: int}>
     */
    public const KINDS = [
        'gas_safety' => ['label' => 'Gas safety', 'months' => 12],
        'eicr' => ['label' => 'Electrical installation (EICR)', 'months' => 60],
        'epc' => ['label' => 'Energy performance (EPC)', 'months' => 120],
        'fire_alarm' => ['label' => 'Fire alarm service', 'months' => 6],
        'sprinklers' => ['label' => 'Sprinkler service', 'months' => 12],
        'boiler' => ['label' => 'Boiler service', 'months' => 12],
        'lightning' => ['label' => 'Lightning protection test', 'months' => 12],
        'legionella' => ['label' => 'Legionella risk assessment', 'months' => 24],
    ];

    public const EXPIRING_DAYS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'issued_on' => 'date', 'expires_on' => 'date', 'satisfactory' => 'boolean', 'user_id' => 'integer'];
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The certificate in force for each building and kind.
     *
     * @return Collection<int, BuildingCertificate>
     */
    public static function current(): Collection
    {
        return self::with('building')->orderByDesc('issued_on')->orderByDesc('id')->get()
            ->unique(fn (BuildingCertificate $certificate): string => $certificate->building_id.':'.$certificate->kind)->values();
    }

    public function label(): string
    {
        return self::KINDS[$this->kind]['label'] ?? $this->kind;
    }

    /**
     * unsatisfactory (the inspection found the installation unsafe or
     * needing work), expired, expiring (within EXPIRING_DAYS) or ok.
     */
    public function status(): string
    {
        return match (true) {
            ! $this->satisfactory => 'unsatisfactory',
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(self::EXPIRING_DAYS)) => 'expiring',
            default => 'ok',
        };
    }
}
