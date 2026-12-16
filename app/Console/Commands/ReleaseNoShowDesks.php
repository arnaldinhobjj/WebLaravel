<?php

namespace App\Console\Commands;

use App\Models\DeskBooking;
use App\Notifications\DueDateReminder;
use App\Support\DeskRelease;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('desks:release-no-shows')]
#[Description('Frees today’s desk bookings nobody checked in to by the release time')]
class ReleaseNoShowDesks extends Command
{
    /**
     * Once the release time has passed, today's bookings made before it and
     * not checked in to are cancelled, and their person is told in the bell.
     * A booking made after the release time is left alone.
     */
    public function handle(): int
    {
        $releaseAt = DeskRelease::todayAt();
        if ($releaseAt === null || now()->lt($releaseAt)) {
            return self::SUCCESS;
        }

        $released = 0;
        DeskBooking::with(['desk', 'user'])->whereDate('booked_on', today())->whereNull('checked_in_at')
            ->where('created_at', '<', $releaseAt)->orderBy('id')
            ->each(function (DeskBooking $booking) use ($releaseAt, &$released): void {
                if (DeskBooking::whereKey($booking->id)->whereNull('checked_in_at')->delete() === 0) {
                    return;
                }
                $released++;
                $booking->user?->notify(new DueDateReminder(
                    "Your desk {$booking->desk->code} was freed",
                    "You hadn’t checked in by {$releaseAt->format('H:i')}, so someone else can book it. If you’re in, book a desk again.",
                    route('desks.index', [], false),
                ));
            });

        $this->info("Freed {$released} ".str('desk')->plural($released).'.');

        return self::SUCCESS;
    }
}
