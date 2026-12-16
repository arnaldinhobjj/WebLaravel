<?php

namespace App\Models;

use App\Support\AppUrl;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A QR poster somewhere on site: scanning it opens a form to report a near
 * miss or hazard there without signing in.
 */
#[Fillable(['name', 'building_id'])]
#[Hidden(['token', 'token_hash'])]
class IncidentReportPoint extends Model
{
    /** Incident types someone can report from a poster. */
    public const TYPES = ['near_miss', 'property_damage', 'environmental', 'security', 'fire', 'other'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['building_id' => 'integer', 'token' => 'encrypted'];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * A new poster with its own secret link.
     */
    public static function createPoster(string $name, ?int $buildingId): self
    {
        $token = Str::random(32);
        $point = new self(['name' => $name, 'building_id' => $buildingId]);
        $point->forceFill(['token' => $token, 'token_hash' => hash('sha256', $token)])->save();

        return $point;
    }

    public static function findByToken(string $token): ?self
    {
        return self::where('token_hash', hash('sha256', $token))->first();
    }

    public function link(): string
    {
        return AppUrl::route('report.show', ['token' => $this->token]);
    }
}
