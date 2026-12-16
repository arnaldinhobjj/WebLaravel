<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

#[Signature('notifications:digest')]
#[Description('Emails people who asked for it one summary of what is waiting in their bell')]
class SendNotificationDigests extends Command
{
    /** At most this many lines in one email; the rest are counted. */
    private const MAX_LINES = 40;

    /**
     * Every morning for "daily", on Mondays for "weekly": the unread bell
     * notifications that arrived since the last summary (or the last day or
     * week). Nothing new, no email.
     */
    public function handle(Mailer $mailer): int
    {
        $frequencies = today()->isMonday() ? ['daily', 'weekly'] : ['daily'];
        $sent = 0;

        User::active()->whereIn('digest_frequency', $frequencies)->orderBy('id')->each(function (User $person) use ($mailer, &$sent): void {
            $since = $person->digest_sent_at ?? now()->sub($person->digest_frequency === 'weekly' ? '7 days' : '1 day');
            $waiting = $person->unreadNotifications()->where('created_at', '>', $since)->latest()->get();
            if ($waiting->isEmpty()) {
                return;
            }

            $lines = $waiting->take(self::MAX_LINES)->map(function (DatabaseNotification $notification): string {
                $title = (string) ($notification->data['title'] ?? 'Reminder');
                $detail = trim((string) ($notification->data['detail'] ?? ''));

                return '• '.$title.($detail !== '' ? " – {$detail}" : '');
            });
            $more = $waiting->count() - $lines->count();
            $count = $waiting->count();
            $period = $person->digest_frequency === 'weekly' ? 'this week' : 'since yesterday';

            // The list goes in as a value, so a ${{ }} in someone's ticket subject stays as typed.
            $delivered = $mailer->send(
                [$person->email => $person->name],
                $count === 1 ? 'Fort Vale: 1 thing for you' : "Fort Vale: {$count} things for you",
                "Hi \${{ recipient.name }},\n\nHere is what arrived in your bell {$period}:\n\n\${{ inputs.waiting }}\n\nYou can change or turn off this summary in your Settings.",
                ['inputs' => ['waiting' => $lines->implode("\n").($more > 0 ? "\n…and {$more} more." : '')]],
                'digest',
                null,
                AppUrl::route('notifications.index'),
            );
            if ($delivered > 0) {
                // The newest one listed, so nothing that lands while this runs is skipped next time.
                $person->forceFill(['digest_sent_at' => $waiting->max('created_at')])->saveQuietly();
                $sent++;
            }
        });

        $this->info("Sent {$sent} ".str('summary')->plural($sent).'.');

        return self::SUCCESS;
    }
}
