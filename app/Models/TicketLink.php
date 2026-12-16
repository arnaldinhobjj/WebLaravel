<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Two tickets marked as related. Stored once per pair, the lower ticket
 * number in ticket_id, so the link reads the same from either ticket.
 */
class TicketLink extends Model
{
    protected $fillable = ['ticket_id', 'related_id', 'user_id'];

    /**
     * Stored next to its tickets, see config/fortvale.php.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'related_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * The two ticket numbers in the order they are stored.
     *
     * @return array{0: int, 1: int}
     */
    public static function pair(Ticket $one, Ticket $other): array
    {
        return [min($one->id, $other->id), max($one->id, $other->id)];
    }
}
