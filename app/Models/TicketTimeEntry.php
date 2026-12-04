<?php

namespace App\Models;

use Database\Factories\TicketTimeEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time someone spent working on a ticket.
 */
class TicketTimeEntry extends Model
{
    /** @use HasFactory<TicketTimeEntryFactory> */
    use HasFactory;

    /** The most one entry can hold: a full day. */
    public const MAX_MINUTES = 24 * 60;

    protected $fillable = ['user_id', 'minutes', 'note'];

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
            'minutes' => 'integer',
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

    /**
     * Minutes from what people type: "45", "45m", "1h", "1h 30m", "1.5h" or "1:30".
     * Null when it can't be read or is outside 1 minute to a day.
     */
    public static function parseMinutes(string $text): ?int
    {
        $text = strtolower(trim($text));

        $minutes = match (true) {
            (bool) preg_match('/^(\d{1,4})\s*(m|min|mins|minutes?)?$/', $text, $m) => (int) $m[1],
            (bool) preg_match('/^(\d{1,2}):([0-5]\d)$/', $text, $m) => (int) $m[1] * 60 + (int) $m[2],
            (bool) preg_match('/^(\d{1,2}(?:[.,]\d{1,2})?)\s*(h|hr|hrs|hours?)$/', $text, $m) => (int) round((float) str_replace(',', '.', $m[1]) * 60),
            (bool) preg_match('/^(\d{1,2})\s*(h|hr|hrs|hours?)\s*(\d{1,2})\s*(m|min|mins|minutes?)?$/', $text, $m) => (int) $m[1] * 60 + (int) $m[3],
            default => null,
        };

        return $minutes !== null && $minutes >= 1 && $minutes <= self::MAX_MINUTES ? $minutes : null;
    }

    /** "45 min", "2 h" or "1 h 30 min". */
    public static function format(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => "{$rest} min",
            $rest === 0 => "{$hours} h",
            default => "{$hours} h {$rest} min",
        };
    }
}
