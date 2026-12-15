<?php

namespace App\Console\Commands;

use App\Http\Controllers\AccountStatusController;
use App\Models\LeaverChecklist;
use App\Support\AccessGuard;
use App\Support\AccessLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('people:deactivate-leavers')]
#[Description('Deactivates the accounts of leavers whose leaving date has passed')]
class DeactivateLeavers extends Command
{
    /**
     * Each leaver checklist turns its person's account off once, the day
     * after they leave. Reactivating them afterwards is left alone.
     */
    public function handle(): int
    {
        $due = LeaverChecklist::with('user')
            ->whereNull('account_deactivated_at')
            ->whereDate('leaves_on', '<', today())
            ->orderBy('id')
            ->get();

        $count = 0;
        foreach ($due as $checklist) {
            $person = $checklist->user;
            if ($person === null || ! $person->isActive()) {
                $checklist->forceFill(['account_deactivated_at' => now()])->save();

                continue;
            }

            try {
                AccessGuard::keepAManager(function () use ($person, $checklist) {
                    $person->deactivate();
                    AccessLog::record('deactivated', $person, ['Automatically, after their leaving date ('.$checklist->leaves_on->toDateString().')', ...array_filter([AccountStatusController::handover($person)])]);
                    $checklist->forceFill(['account_deactivated_at' => now()])->save();
                });
                $count++;
            } catch (ValidationException) {
                $this->warn("{$person->name} wasn’t deactivated: nobody else could then manage tags and people.");
            }
        }

        $this->info("Deactivated {$count} ".str('account')->plural($count).'.');

        return self::SUCCESS;
    }
}
