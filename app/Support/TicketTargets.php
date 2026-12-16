<?php

namespace App\Support;

use App\Enums\TicketPriority;
use App\Models\AppSetting;
use App\Models\Ticket;
use Carbon\CarbonInterface;

/**
 * Response targets (SLAs) per ticket priority: hours to the first reply and
 * hours to resolve, counted on the clock from when the ticket was opened.
 * An empty target means none.
 */
class TicketTargets
{
    /** @var array<string, array{respond: int|null, resolve: int|null}> */
    public const DEFAULTS = [
        'urgent' => ['respond' => 1, 'resolve' => 4],
        'high' => ['respond' => 4, 'resolve' => 24],
        'normal' => ['respond' => 8, 'resolve' => 72],
        'low' => ['respond' => 24, 'resolve' => 120],
    ];

    /** Warn when this share of the time has gone. */
    public const WARN_AT = 0.75;

    public const STATES = [
        'met' => 'Met',
        'missed' => 'Missed',
        'overdue' => 'Overdue',
        'due_soon' => 'Due soon',
        'on_track' => 'On track',
    ];

    /**
     * @return array<string, array{respond: int|null, resolve: int|null}>
     */
    public static function all(): array
    {
        $saved = (array) AppSetting::get('tickets.targets', []);

        return collect(self::DEFAULTS)->map(fn (array $default, string $priority): array => [
            'respond' => array_key_exists($priority, $saved) ? self::hours($saved[$priority]['respond'] ?? null) : $default['respond'],
            'resolve' => array_key_exists($priority, $saved) ? self::hours($saved[$priority]['resolve'] ?? null) : $default['resolve'],
        ])->all();
    }

    /**
     * @param  array<string, array{respond: int|null, resolve: int|null}>  $targets
     */
    public static function save(array $targets): void
    {
        AppSetting::put('tickets.targets', $targets);
    }

    /**
     * Sets a ticket's respond-by and resolve-by times from its opening time and priority.
     */
    public static function stamp(Ticket $ticket): void
    {
        $target = self::all()[$ticket->priority->value] ?? ['respond' => null, 'resolve' => null];
        $opened = $ticket->created_at ?? now();

        $ticket->respond_by = $target['respond'] ? $opened->copy()->addHours($target['respond']) : null;
        $ticket->resolve_by = $target['resolve'] ? $opened->copy()->addHours($target['resolve']) : null;
    }

    /**
     * Where the ticket stands against its first-reply target, or null without one.
     */
    public static function respondState(Ticket $ticket): ?string
    {
        return self::state($ticket, $ticket->respond_by, $ticket->first_replied_at, $ticket->status->isActive());
    }

    /**
     * Where the ticket stands against its resolve target, or null without one.
     */
    public static function resolveState(Ticket $ticket): ?string
    {
        return self::state($ticket, $ticket->resolve_by, $ticket->status->isActive() ? null : ($ticket->resolved_at ?? $ticket->updated_at), $ticket->status->isActive());
    }

    private static function state(Ticket $ticket, ?CarbonInterface $due, ?CarbonInterface $doneAt, bool $active): ?string
    {
        if ($due === null) {
            return null;
        }
        if ($doneAt !== null) {
            return $doneAt->lte($due) ? 'met' : 'missed';
        }
        if (! $active) {
            return null;
        }
        if (now()->gt($due)) {
            return 'overdue';
        }

        $opened = $ticket->created_at ?? now();
        $total = max(1, $opened->diffInSeconds($due));

        return $opened->diffInSeconds(now()) >= $total * self::WARN_AT ? 'due_soon' : 'on_track';
    }

    private static function hours(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * @return list<string>
     */
    public static function priorities(): array
    {
        return array_map(fn (TicketPriority $priority): string => $priority->value, array_reverse(TicketPriority::cases()));
    }
}
