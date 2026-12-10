<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone going to an event, or waiting for a place.
 */
#[Fillable(['company_event_id', 'user_id', 'status', 'answer'])]
class EventSignup extends Model
{
    protected $table = 'company_event_signups';

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['company_event_id' => 'integer', 'user_id' => 'integer'];
    }

    /**
     * @return BelongsTo<CompanyEvent, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(CompanyEvent::class, 'company_event_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
