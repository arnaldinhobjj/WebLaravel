<?php

namespace App\Support;

use App\Models\User;
use App\Services\Email\Mailer;
use Illuminate\Support\Facades\Password;

/**
 * Emails a new person a link to choose their own first password, instead of
 * someone typing one for them. The link works for a week (the "invites"
 * password broker in config/auth.php).
 */
class Invitations
{
    public const BROKER = 'invites';

    public function __construct(private Mailer $mailer) {}

    /**
     * @return bool Whether the email went.
     */
    public function send(User $person, ?User $invitedBy = null): bool
    {
        $token = Password::broker(self::BROKER)->createToken($person);
        $from = $invitedBy !== null ? "{$invitedBy->name} has added you" : 'You’ve been added';

        return $this->mailer->send(
            [$person->email => $person->name],
            'You’re invited to Fort Vale',
            "Hi {$person->name},\n\n{$from} to Fort Vale. Use the link below to choose your password and sign in. It works for a week.\n\nYou’ll sign in with this email address: {$person->email}",
            [],
            'invite',
            $invitedBy,
            AppUrl::route('invite.accept', ['token' => $token, 'email' => $person->email]),
        ) > 0;
    }
}
