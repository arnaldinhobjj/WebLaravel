<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\EmailCopyChannel;
use App\Support\BellAreas;
use Illuminate\Notifications\Notification;

/**
 * A heads-up in the bell that a date is coming up, such as the last day to
 * give notice on a contract or the end of a warranty.
 */
class DueDateReminder extends Notification
{
    /**
     * @param  string  $url  A path inside Fort Vale, e.g. "/contracts/3".
     */
    public function __construct(public string $title, public string $detail, public string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User || BellAreas::isAlwaysOn($this->url)) {
            return ['database'];
        }

        return match ($notifiable->bellChoiceFor(BellAreas::forUrl($this->url))) {
            'off' => [],
            'email' => ['database', EmailCopyChannel::class],
            default => ['database'],
        };
    }

    /**
     * @return array{title: string, detail: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'detail' => $this->detail, 'url' => $this->url];
    }
}
