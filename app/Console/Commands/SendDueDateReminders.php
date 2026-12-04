<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Models\Equipment;
use App\Models\User;
use App\Notifications\DueDateReminder;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

#[Signature('reminders:send')]
#[Description('Puts reminders in the bell for contract notice dates and warranties that are about to end')]
class SendDueDateReminders extends Command
{
    /** Days before a contract's notice-by date to remind its owner. */
    public const CONTRACT_MILESTONES = [30, 7, 0];

    /** Days before a warranty ends to remind the holder and equipment managers. */
    public const WARRANTY_MILESTONES = [60, 14];

    public function handle(): int
    {
        $sent = $this->remindContractOwners() + $this->remindAboutWarranties();
        $this->info("Sent {$sent} ".str('reminder')->plural($sent).'.');

        return self::SUCCESS;
    }

    private function remindContractOwners(): int
    {
        $sent = 0;
        foreach (Contract::with(['owner', 'supplier'])->whereNotNull('owner_id')->get() as $contract) {
            $noticeBy = $contract->hasEnded() ? null : $contract->noticeBy();
            $milestone = $noticeBy === null ? null : $this->milestone($noticeBy, self::CONTRACT_MILESTONES);
            if ($milestone === null || $contract->owner === null) {
                continue;
            }

            $title = $milestone === 0
                ? "Today is the last day to give notice on {$contract->title}"
                : "Give notice on {$contract->title} by {$noticeBy->format('j M Y')} if you want it to end";
            $sent += $this->sendOnce(
                "contract:{$contract->id}:{$noticeBy->toDateString()}:{$milestone}",
                collect([$contract->owner]),
                new DueDateReminder($title, collect([$contract->supplier?->name, $contract->stateLabel()])->filter()->implode(' · '), route('contracts.show', $contract, false)),
            );
        }

        return $sent;
    }

    private function remindAboutWarranties(): int
    {
        $managers = null;
        $sent = 0;
        $ending = Equipment::with('assignedTo')->where('status', '!=', 'retired')
            ->whereBetween('warranty_ends_on', [today(), today()->addDays(max(self::WARRANTY_MILESTONES))])->get();

        foreach ($ending as $equipment) {
            $milestone = $this->milestone($equipment->warranty_ends_on, self::WARRANTY_MILESTONES);
            if ($milestone === null) {
                continue;
            }

            $managers ??= User::with(['tags', 'department.tags'])->get()->filter(fn (User $user): bool => $user->hasPermission('equipment.edit'));
            $sent += $this->sendOnce(
                "warranty:{$equipment->id}:{$equipment->warranty_ends_on->toDateString()}:{$milestone}",
                $managers->concat([$equipment->assignedTo])->filter()->unique('id')->values(),
                new DueDateReminder(
                    "The warranty on {$equipment->label()} ends {$equipment->warranty_ends_on->format('j M Y')}",
                    'Report any faults before then.',
                    route('equipment.show', $equipment, false),
                ),
            );
        }

        return $sent;
    }

    /**
     * The nearest reminder point the date has reached, e.g. 7 when it is 5
     * days away and the points are 30, 7 and 0. Null when it is further off
     * than every point or already past.
     *
     * @param  list<int>  $milestones
     */
    private function milestone(CarbonInterface $date, array $milestones): ?int
    {
        $daysLeft = (int) today()->diffInDays($date->copy()->startOfDay(), false);
        $reached = array_filter($milestones, fn (int $milestone): bool => $daysLeft >= 0 && $daysLeft <= $milestone);

        return $reached === [] ? null : min($reached);
    }

    /**
     * Sends the reminder unless one with the same key went out before.
     *
     * @param  Collection<int, User>  $recipients
     */
    private function sendOnce(string $key, Collection $recipients, DueDateReminder $reminder): int
    {
        $sent = DB::connection(config('fortvale.connections.people'))->table('sent_reminders');
        if ($recipients->isEmpty() || $sent->clone()->where('reminder_key', $key)->exists()) {
            return 0;
        }

        Notification::send($recipients, $reminder);
        $sent->insert(['reminder_key' => $key, 'sent_at' => now()]);

        return $recipients->count();
    }
}
