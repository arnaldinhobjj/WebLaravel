<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A monthly functional test or an annual full-duration test of an
 * emergency light.
 */
#[Fillable(['tested_on', 'kind', 'result', 'notes', 'user_id'])]
class EmergencyLightTest extends Model
{
    /** @var array<string, string> */
    public const KINDS = ['monthly' => 'Monthly flick test', 'annual' => 'Annual 3-hour test'];

    /** @var array<string, string> */
    public const RESULTS = ['pass' => 'Lit', 'fail' => 'Failed'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['emergency_light_id' => 'integer', 'tested_on' => 'date'];
    }

    /**
     * @return BelongsTo<EmergencyLight, $this>
     */
    public function light(): BelongsTo
    {
        return $this->belongsTo(EmergencyLight::class, 'emergency_light_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
