<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use Illuminate\Notifications\Notification;

/**
 * Sends a bell item by email too, for people who chose "Bell and email" for
 * its area. Goes through the Mailer, so a failed send is logged rather than
 * stopping the reminders for everyone else.
 */
class EmailCopyChannel
{
    public function __construct(private Mailer $mailer) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User || ! $notification instanceof DueDateReminder) {
            return;
        }

        // Title and detail go in as values, so a ${{ }} someone typed stays as typed.
        $this->mailer->send(
            [$notifiable->email => $notifiable->name],
            'Fort Vale: ${{ inputs.title }}',
            "\${{ inputs.title }}\n\n\${{ inputs.detail }}\n\nYou can choose which areas email you in your Settings.",
            ['inputs' => ['title' => $notification->title, 'detail' => $notification->detail]],
            'bell',
            null,
            AppUrl::path($notification->url),
        );
    }
}
