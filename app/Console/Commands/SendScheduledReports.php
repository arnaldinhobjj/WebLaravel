<?php

namespace App\Console\Commands;

use App\Models\ReportSubscription;
use App\Services\Email\Mailer;
use App\Services\ScheduledReports;
use App\Support\AppUrl;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Throwable;

#[Signature('reports:send-scheduled')]
#[Description('Emails the reports people asked for as PDFs, on Mondays and the 1st of the month')]
class SendScheduledReports extends Command
{
    /**
     * Each report is built with what its person may see today. Someone who
     * has left, or lost access to the report, is skipped and their request
     * removed.
     */
    public function handle(Mailer $mailer, ScheduledReports $reports): int
    {
        $sent = 0;
        foreach (ReportSubscription::with('user')->orderBy('id')->get() as $subscription) {
            if (! $subscription->isDueOn(today())) {
                continue;
            }
            $person = $subscription->user;
            if ($person === null || $person->deactivated_at !== null || ! array_key_exists($subscription->report, ScheduledReports::for($person))) {
                $subscription->delete();

                continue;
            }

            Auth::setUser($person);
            $local = tempnam(sys_get_temp_dir(), 'report');
            try {
                $pdf = $reports->build($person, $subscription->report);
                file_put_contents($local, $pdf['content']);
                $mailer->send(
                    [$person->email => $person->name],
                    'Your report: ${{ report }}',
                    "Hello \${{ recipient.name }},\n\nYour \${{ frequency }} \${{ report }} report is attached as a PDF.\n\nTo change or stop it, open Emailed reports in Fort Vale.",
                    ['report' => $pdf['title'], 'frequency' => $subscription->frequency === 'monthly' ? 'monthly' : 'weekly'],
                    'report',
                    link: AppUrl::route(ScheduledReports::REPORTS[$subscription->report]['route']),
                    files: [['name' => $pdf['name'], 'mime' => 'application/pdf', 'size' => strlen($pdf['content']), 'local' => $local]],
                );
                $subscription->update(['last_sent_on' => today()]);
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            } finally {
                @unlink($local);
            }
        }
        $this->info("Sent {$sent} ".str('report')->plural($sent).'.');

        return self::SUCCESS;
    }
}
