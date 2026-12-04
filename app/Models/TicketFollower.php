<?php

namespace App\Models;

use Database\Factories\TicketFollowerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone following a ticket: they get its reply and status emails.
 */
class TicketFollower extends Model
{
    /** @use HasFactory<TicketFollowerFactory> */
    use HasFactory;

    protected $fillable = ['ticket_id', 'user_id'];

    /**
     * Stored next to its ticket, see config/fortvale.php.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * Oracle's driver returns numbers as strings; keep ids comparable everywhere.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
