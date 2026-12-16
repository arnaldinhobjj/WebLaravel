<?php

namespace App\Support;

use App\Models\User;
use App\Services\Email\Mailer;

/**
 * Tells someone by email when another person changed how they sign in, so a
 * takeover of their account can't go unnoticed. Also holds the rule for who
 * may make those changes.
 */
class AccountAlerts
{
    public const REFUSED = 'You can’t change how someone signs in when they can do things you can’t. Ask someone with at least their access.';

    public function __construct(private Mailer $mailer) {}

    /**
     * Whether $actor may change $person's password, email or two-step
     * sign-in: only for themselves, or for people who can't do anything the
     * actor can't.
     */
    public static function mayChangeSignIn(User $actor, User $person): bool
    {
        return $actor->is($person) || array_diff($person->permissions(), $actor->permissions()) === [];
    }

    public function send(User $person, string $change, User $by): void
    {
        $this->mailer->send(
            [$person->email => $person->name],
            'Your Fort Vale sign-in was changed',
            "Hi {$person->name},\n\n{$by->name} {$change}.\n\nIf you didn’t expect this, tell your manager or IT straight away.",
            [],
            'security',
            null,
            AppUrl::route('login'),
        );
    }
}
