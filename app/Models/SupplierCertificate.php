<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate a supplier must keep current, such as insurance or an ISO
 * standard. One of each kind per supplier: a renewal replaces the old one.
 */
#[Fillable(['supplier_id', 'type', 'reference', 'expires_on', 'covers_subcontractors', 'added_by_id'])]
class SupplierCertificate extends Model
{
    /** @var array<string, string> */
    public const TYPES = [
        'public_liability' => 'Public liability insurance',
        'employers_liability' => 'Employer’s liability insurance',
        'iso_9001' => 'ISO 9001 (quality)',
        'iso_14001' => 'ISO 14001 (environment)',
        'iso_45001' => 'ISO 45001 (health and safety)',
        'iso_27001' => 'ISO 27001 (information security)',
    ];

    /** Certificates running out within this many days are flagged. */
    public const WARN_DAYS = 30;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['supplier_id' => 'integer', 'added_by_id' => 'integer', 'expires_on' => 'date', 'covers_subcontractors' => 'boolean'];
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @param  Builder<SupplierCertificate>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->where('expires_on', '<', today()->toDateString());
    }

    /**
     * Still valid, but running out within the warning window.
     *
     * @param  Builder<SupplierCertificate>  $query
     */
    public function scopeExpiring(Builder $query): void
    {
        $query->where('expires_on', '>=', today()->toDateString())->where('expires_on', '<', today()->addDays(self::WARN_DAYS + 1)->toDateString());
    }

    /**
     * When the supplier's certificate of this type runs out, or null if it
     * has none or it has already run out. For a subcontractor, only cover
     * the supplier has extended to its subcontractors counts.
     */
    public static function inDateUntil(int $supplierId, string $type, bool $forSubcontractor = false): ?CarbonImmutable
    {
        $certificate = self::where('supplier_id', $supplierId)->where('type', $type)
            ->when($forSubcontractor, fn (Builder $query) => $query->where('covers_subcontractors', true))->first();

        return $certificate === null || $certificate->state() === 'expired' ? null : $certificate->expires_on->toImmutable();
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /**
     * 'expired', 'expiring' or 'valid'.
     */
    public function state(): string
    {
        return match (true) {
            $this->expires_on->lt(today()) => 'expired',
            $this->expires_on->lte(today()->addDays(self::WARN_DAYS)) => 'expiring',
            default => 'valid',
        };
    }
}
