<?php

namespace App\Console\Commands;

use App\Models\Contract;
use App\Models\CorrectiveAction;
use App\Models\Equipment;
use App\Models\SupplierCertificate;
use App\Models\TrainingRecord;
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
#[Description('Puts reminders in the bell for contract notice dates, warranties, training, corrective actions and supplier certificates')]
class SendDueDateReminders extends Command
{
    /** Days before a contract's notice-by date to remind its owner. */
    public const CONTRACT_MILESTONES = [30, 7, 0];

    /** Days before a warranty ends to remind the holder and equipment managers. */
    public const WARRANTY_MILESTONES = [60, 14];

    /** Days before a training certificate runs out to remind the person who holds it. */
    public const TRAINING_MILESTONES = [30, 7];

    /** Days before a corrective action is due to remind its owner. */
    public const ACTION_MILESTONES = [3, 0];

    /** Days before a supplier certificate runs out to remind supplier managers. */
    public const SUPPLIER_CERTIFICATE_MILESTONES = [30, 7];

    public function handle(): int
    {
        $sent = $this->remindContractOwners() + $this->remindAboutWarranties() + $this->remindAboutTraining()
            + $this->remindActionOwners() + $this->remindAboutSupplierCertificates();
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
     * Certificates running out, unless the person has already done the course again.
     */
    private function remindAboutTraining(): int
    {
        $sent = 0;
        $ending = TrainingRecord::with(['user', 'course'])
            ->whereBetween('expires_on', [today()->toDateString(), today()->addDays(max(self::TRAINING_MILESTONES))->toDateString()])
            ->whereNotExists(fn ($newer) => $newer->from('training_records as newer')
                ->whereColumn('newer.user_id', 'training_records.user_id')
                ->whereColumn('newer.training_course_id', 'training_records.training_course_id')
                ->whereColumn('newer.completed_on', '>', 'training_records.completed_on'))
            ->get();

        foreach ($ending as $record) {
            $milestone = $this->milestone($record->expires_on, self::TRAINING_MILESTONES);
            if ($milestone === null || $record->user === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "training:{$record->id}:{$record->expires_on->toDateString()}:{$milestone}",
                collect([$record->user]),
                new DueDateReminder(
                    "Your {$record->course->name} certificate runs out {$record->expires_on->format('j M Y')}",
                    'Book a refresher before then.',
                    route('training.index', [], false),
                ),
            );
        }

        return $sent;
    }

    private function remindActionOwners(): int
    {
        $sent = 0;
        $due = CorrectiveAction::with('owner')->whereNull('done_at')->whereNotNull('owner_id')
            ->whereBetween('due_on', [today()->toDateString(), today()->addDays(max(self::ACTION_MILESTONES))->toDateString()])->get();

        foreach ($due as $action) {
            $milestone = $this->milestone($action->due_on, self::ACTION_MILESTONES);
            if ($milestone === null || $action->owner === null) {
                continue;
            }

            $sent += $this->sendOnce(
                "action:{$action->id}:{$action->due_on->toDateString()}:{$milestone}",
                collect([$action->owner]),
                new DueDateReminder(
                    $milestone === 0 ? "{$action->title} is due today" : "{$action->title} is due {$action->due_on->format('j M Y')}",
                    'Corrective action · mark it done with a note when it is.',
                    route('corrective-actions.index', [], false),
                ),
            );
        }

        return $sent;
    }

    private function remindAboutSupplierCertificates(): int
    {
        $managers = null;
        $sent = 0;
        $ending = SupplierCertificate::with('supplier')
            ->whereBetween('expires_on', [today()->toDateString(), today()->addDays(max(self::SUPPLIER_CERTIFICATE_MILESTONES))->toDateString()])->get();

        foreach ($ending as $certificate) {
            $milestone = $this->milestone($certificate->expires_on, self::SUPPLIER_CERTIFICATE_MILESTONES);
            if ($milestone === null || $certificate->supplier === null) {
                continue;
            }

            $managers ??= User::with(['tags', 'department.tags'])->get()->filter(fn (User $user): bool => $user->hasPermission('suppliers.edit'))->values();
            $sent += $this->sendOnce(
                "supplier-certificate:{$certificate->id}:{$certificate->expires_on->toDateString()}:{$milestone}",
                $managers,
                new DueDateReminder(
                    "{$certificate->supplier->name}’s {$certificate->typeLabel()} runs out {$certificate->expires_on->format('j M Y')}",
                    'Ask them for the renewed certificate.',
                    route('suppliers.show', $certificate->supplier_id, false).'#certificates',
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
