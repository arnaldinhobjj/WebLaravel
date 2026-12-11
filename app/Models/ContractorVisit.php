<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A contractor (and their team) signed in to work on site.
 */
#[Fillable(['company', 'supplier_id', 'contact_name', 'phone', 'headcount', 'work', 'building_id', 'location', 'host_id', 'rams_checked', 'inducted', 'insured_until', 'insurance_seen', 'signed_in_at', 'expected_out_at', 'signed_out_at', 'signed_in_by_id', 'notes'])]
class ContractorVisit extends Model
{
    public const TABS = ['on_site' => 'On site', 'today' => 'Today', 'all' => 'All visits'];

    /** The most people one sign-in can cover. */
    public const MAX_HEADCOUNT = 50;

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
            'supplier_id' => 'integer', 'building_id' => 'integer', 'host_id' => 'integer', 'signed_in_by_id' => 'integer', 'headcount' => 'integer',
            'rams_checked' => 'boolean', 'inducted' => 'boolean', 'insured_until' => 'date', 'insurance_seen' => 'boolean',
            'signed_in_at' => 'datetime', 'expected_out_at' => 'datetime', 'signed_out_at' => 'datetime',
        ];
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
    public function host(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @param  Builder<ContractorVisit>  $query
     */
    public function scopeOnSite(Builder $query): void
    {
        $query->whereNull('signed_out_at');
    }

    /**
     * @param  Builder<ContractorVisit>  $query
     */
    public function scopeInTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'on_site' => $query->whereNull('signed_out_at'),
            'today' => $query->where(fn ($inner) => $inner->where('signed_in_at', '>=', today())->orWhereNull('signed_out_at')),
            default => null,
        };
    }

    /**
     * Still here after they said they'd leave.
     */
    public function isOverstaying(): bool
    {
        return $this->signed_out_at === null && $this->expected_out_at !== null && $this->expected_out_at->isPast();
    }

    /**
     * Contractors' in-date site inductions, keyed by name and company, to
     * show whether whoever signs in has been inducted.
     *
     * @return Collection<string, SiteInduction>
     */
    public static function validInductions(): Collection
    {
        return SiteInduction::whereNull('user_id')->whereDate('expires_on', '>=', today())->orderBy('expires_on')->get()
            ->keyBy(fn (SiteInduction $induction): string => self::inductionKey((string) $induction->contractor_name, (string) $induction->company));
    }

    public static function inductionKey(string $name, string $company): string
    {
        return Str::lower(trim($name)).'|'.Str::lower(trim($company));
    }

    public function inductionKeyForVisit(): string
    {
        return self::inductionKey($this->contact_name, $this->company);
    }
}
