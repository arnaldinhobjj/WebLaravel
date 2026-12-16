<?php

namespace App\Support;

use App\Models\LoneWorkSession;
use App\Models\OnCallWeek;
use App\Models\SosAlert;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Services\Email\Mailer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Raising an SOS and telling the people who can help: whoever is on call
 * this week and every lone working monitor, by bell and by email.
 */
class SosAlerts
{
    public function __construct(private Mailer $mailer, private UrgentAlerts $urgent) {}

    /**
     * @param  array{latitude?: float|null, longitude?: float|null, accuracy_metres?: int|null, location?: string|null}  $where
     */
    public function raise(User $person, array $where): SosAlert
    {
        $session = LoneWorkSession::active()->where('user_id', $person->id)->first();
        $alert = SosAlert::create([
            'user_id' => $person->id,
            'lone_work_session_id' => $session?->id,
            'location' => ($where['location'] ?? null) ?: $session?->location,
            'latitude' => $where['latitude'] ?? null,
            'longitude' => $where['longitude'] ?? null,
            'accuracy_metres' => $where['accuracy_metres'] ?? null,
            'raised_at' => now(),
        ]);

        $this->alert($alert->setRelation('user', $person)->setRelation('session', $session), email: true);
        $this->urgent->send('sos', "SOS: {$person->name} needs help at {$alert->whereabouts()}.", route('lone-working.index', [], false).'#sos-'.$alert->id);

        return $alert;
    }

    /**
     * Bell (and, the first time, email) to everyone who can help.
     */
    public function alert(SosAlert $alert, bool $email): int
    {
        $people = $this->responders($alert);
        if ($people->isEmpty()) {
            return 0;
        }

        $name = $alert->user->name;
        $phone = $alert->session?->phone;
        $detail = "At {$alert->whereabouts()}, raised {$alert->raised_at->format('H:i')}.".($phone ? " Call {$phone}." : '');
        Notification::send($people, new DueDateReminder("SOS from {$name}", $detail, route('lone-working.index', [], false).'#sos-'.$alert->id));

        if ($email) {
            $map = $alert->mapUrl();
            // Typed text goes in as values, so a ${{ }} in a location stays as typed.
            $this->mailer->send(
                $people->mapWithKeys(fn (User $person): array => [$person->email => $person->name])->all(),
                'SOS: ${{ inputs.name }} needs help',
                "\${{ inputs.name }} pressed the SOS button at {$alert->raised_at->format('H:i')}.\n\nWhere: \${{ inputs.where }}".($map ? "\nMap: {$map}" : '')."\${{ inputs.phone }}\n\nOpen Fort Vale and say you are dealing with it, so the others know.",
                ['inputs' => ['name' => $name, 'where' => $alert->whereabouts(), 'phone' => $phone ? "\nPhone: {$phone}" : '']],
                'sos',
                null,
                AppUrl::route('lone-working.index').'#sos-'.$alert->id,
            );
        }

        return $people->count();
    }

    /**
     * Whoever is on call this week and the active lone working monitors, not the person in trouble.
     *
     * @return Collection<int, User>
     */
    public function responders(SosAlert $alert): Collection
    {
        $monitors = User::withPermissionsLoaded(User::active()->with(['tags', 'department.tags'])->get())
            ->filter(fn (User $person): bool => $person->hasPermission('lone_working.monitor'));
        $onCall = OnCallWeek::current()?->user;
        if ($onCall !== null && $onCall->isActive()) {
            $monitors->push($onCall);
        }

        return $monitors->unique('id')->reject(fn (User $person): bool => $person->id === $alert->user_id)->values();
    }
}
