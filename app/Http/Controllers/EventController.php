<?php

namespace App\Http\Controllers;

use App\Models\CompanyEvent;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use App\Support\IcsCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Company events people sign up to, with a waiting list once they are full.
 */
class EventController extends Controller
{
    public const TABS = ['upcoming' => 'Coming up', 'mine' => 'Signed up', 'past' => 'Past'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'upcoming';
        $me = CurrentUser::get();

        $events = CompanyEvent::with(['signups' => fn ($query) => $query->select(['id', 'company_event_id', 'user_id', 'status'])])
            ->when($tab === 'upcoming', fn ($query) => $query->where('starts_at', '>=', now()->startOfDay())->orderBy('starts_at'))
            ->when($tab === 'mine', fn ($query) => $query->upcoming()->whereHas('signups', fn ($signups) => $signups->where('user_id', $me->id))->orderBy('starts_at'))
            ->when($tab === 'past', fn ($query) => $query->where('starts_at', '<', now()->startOfDay())->orderByDesc('starts_at'))
            ->paginate(25)->withQueryString();

        return view('events.index', ['events' => $events, 'tab' => $tab, 'me' => $me]);
    }

    public function create(): View
    {
        return view('events.form', ['event' => new CompanyEvent]);
    }

    public function store(Request $request): RedirectResponse
    {
        $event = CompanyEvent::create([...$this->validated($request), 'organiser_id' => CurrentUser::get()->id]);

        return redirect()->route('events.show', $event)->with('status', 'Event added. People can sign up from now.');
    }

    public function show(CompanyEvent $event): View
    {
        $event->load(['organiser', 'signups.user']);
        $me = CurrentUser::get();

        return view('events.show', [
            'event' => $event,
            'mySignup' => $event->signups->firstWhere('user_id', $me->id),
            'mayManage' => $event->isManagedBy($me),
        ]);
    }

    public function edit(CompanyEvent $event): View
    {
        abort_unless($event->isManagedBy(CurrentUser::get()) && $event->cancelled_at === null, 403);

        return view('events.form', ['event' => $event]);
    }

    /**
     * Saves the changes. More places move people up from the waiting list;
     * fewer places never take one away from someone already going.
     */
    public function update(Request $request, CompanyEvent $event): RedirectResponse
    {
        abort_unless($event->isManagedBy(CurrentUser::get()) && $event->cancelled_at === null, 403);
        $data = $this->validated($request, $event);

        $moved = DB::connection($event->getConnectionName())->transaction(function () use ($event, $data): int {
            $current = $this->lockWhileOn($event);
            $current->update($data);

            return $this->fillPlaces($current);
        });

        return redirect()->route('events.show', $event)->with('status', 'Saved.'.($moved > 0 ? " {$moved} ".str('person')->plural($moved).' moved up from the waiting list.' : ''));
    }

    /**
     * Calls the event off and tells everyone signed up.
     */
    public function cancel(CompanyEvent $event): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($event->isManagedBy($me) && $event->cancelled_at === null, 403);

        DB::connection($event->getConnectionName())->transaction(fn () => $this->lockWhileOn($event)->update(['cancelled_at' => now()]));
        foreach ($event->signups()->with('user')->get() as $signup) {
            if ($signup->user && $signup->user_id !== $me->id) {
                $signup->user->notify(new DueDateReminder("Cancelled: {$event->title}", "The {$event->starts_at->format('j M')} event has been called off.", route('events.show', $event, false)));
            }
        }

        return redirect()->route('events.show', $event)->with('status', 'Event cancelled. Everyone signed up has been told.');
    }

    /**
     * Signs me up: a place if there is one, otherwise the waiting list.
     */
    public function signUp(Request $request, CompanyEvent $event): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validateWithBag('signup', [
            'answer' => [$event->ask ? 'required' : 'nullable', 'string', 'max:200'],
        ], ['answer.required' => 'Please answer the organiser’s question.']);

        $status = DB::connection($event->getConnectionName())->transaction(function () use ($event, $me, $data): string {
            $event = CompanyEvent::lockForUpdate()->findOrFail($event->id);
            if (! $event->signupsOpen()) {
                throw ValidationException::withMessages(['answer' => 'Sign-ups for this event have closed.'])->errorBag('signup');
            }
            if ($event->signups()->where('user_id', $me->id)->exists()) {
                throw ValidationException::withMessages(['answer' => 'You’re already signed up.'])->errorBag('signup');
            }

            $status = $event->placesLeft() === 0 ? 'waitlist' : 'going';
            $event->signups()->create(['user_id' => $me->id, 'status' => $status, 'answer' => $event->ask ? $data['answer'] : null]);

            return $status;
        });

        return redirect()->route('events.show', $event)->with('status', $status === 'going' ? 'You’re going. See you there.' : 'The event is full, so you’re on the waiting list. You’ll be told in the bell if a place comes up.');
    }

    /**
     * Takes me off the event; my place goes to the first person waiting.
     */
    public function withdraw(CompanyEvent $event): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_if($event->starts_at->isPast(), 403);

        DB::connection($event->getConnectionName())->transaction(function () use ($event, $me): void {
            $event = CompanyEvent::lockForUpdate()->findOrFail($event->id);
            $event->signups()->where('user_id', $me->id)->delete();
            $this->fillPlaces($event->fresh());
        });

        return redirect()->route('events.show', $event)->with('status', 'You’re no longer signed up.');
    }

    /**
     * The event as a calendar file to add to Outlook or a phone.
     */
    public function calendar(CompanyEvent $event): Response
    {
        $calendar = (new IcsCalendar($event->title))->timed(
            "event-{$event->id}@".parse_url(config('app.url'), PHP_URL_HOST),
            $event->title,
            $event->starts_at,
            $event->ends_at ?? $event->starts_at->copy()->addHour(),
            $event->location,
            route('events.show', $event),
        );

        return response($calendar->render(), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="event-'.$event->id.'.ics"',
        ]);
    }

    /**
     * The event as it is now, locked, as long as nobody has cancelled it
     * since this request loaded it.
     */
    private function lockWhileOn(CompanyEvent $event): CompanyEvent
    {
        $current = CompanyEvent::whereKey($event->id)->lockForUpdate()->firstOrFail();
        abort_unless($current->cancelled_at === null, 409, 'This event has just been cancelled; reload the page.');

        return $current;
    }

    /**
     * Moves people up from the waiting list, oldest first, while there are
     * places, and tells each of them in the bell.
     */
    private function fillPlaces(CompanyEvent $event): int
    {
        if ($event->cancelled_at !== null || $event->starts_at->isPast()) {
            return 0;
        }

        $event->load('signups');
        $free = $event->placesLeft();
        $waiting = $event->signups->where('status', 'waitlist');
        $moving = $free === null ? $waiting : $waiting->take($free);

        foreach ($moving as $signup) {
            $signup->update(['status' => 'going']);
            $signup->user?->notify(new DueDateReminder("A place came up: {$event->title}", "You’re now going on {$event->starts_at->format('D j M, H:i')}.", route('events.show', $event, false)));
        }

        return $moving->count();
    }

    /**
     * @return array{title: string, description: ?string, location: ?string, starts_at: string, ends_at: ?string, capacity: ?int, signups_close_at: ?string, ask: ?string}
     */
    private function validated(Request $request, ?CompanyEvent $event = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'location' => ['nullable', 'string', 'max:150'],
            'starts_at' => ['required', 'date', $event?->starts_at->isPast() ? 'date' : 'after:now'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'signups_close_at' => ['nullable', 'date', 'before_or_equal:starts_at'],
            'ask' => ['nullable', 'string', 'max:150'],
        ], [
            'starts_at.after' => 'Pick a time in the future.',
            'signups_close_at.before_or_equal' => 'Sign-ups must close by the time the event starts.',
        ]);

        return [
            'title' => $data['title'], 'description' => $data['description'] ?? null, 'location' => $data['location'] ?? null,
            'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'] ?? null, 'capacity' => isset($data['capacity']) ? (int) $data['capacity'] : null,
            'signups_close_at' => $data['signups_close_at'] ?? null, 'ask' => $data['ask'] ?? null,
        ];
    }
}
