<?php

namespace App\Http\Controllers;

use App\Models\ContractorVisit;
use App\Models\RollCall;
use App\Models\RollCallEntry;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fire roll calls: when the alarm sounds, a list of everyone who may be on
 * site (staff in the office or who haven't said where they are, visitors
 * and contractors signed in) to tick off at the assembly point.
 */
class RollCallController extends Controller
{
    public function index(): View
    {
        return view('roll-call.index', [
            'open' => RollCall::whereNull('finished_at')->latest('started_at')->first(),
            'rollCalls' => RollCall::with('startedBy')->whereNotNull('finished_at')
                ->withCount(['entries', 'entries as safe_count' => fn ($query) => $query->where('status', 'safe'), 'entries as missing_count' => fn ($query) => $query->whereNull('status')])
                ->orderByDesc('started_at')->paginate(20),
        ]);
    }

    /**
     * Starts a roll call with everyone who may be on site now, or opens the
     * one already running. The other people who take roll calls get a bell.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['kind' => ['required', Rule::in(array_keys(RollCall::KINDS))]]);
        if ($open = RollCall::whereNull('finished_at')->first()) {
            return redirect()->route('roll-call.show', $open)->with('status', 'A roll call is already running.');
        }

        $me = CurrentUser::get();
        try {
            $rollCall = DB::connection((new RollCall)->getConnectionName())->transaction(function () use ($data, $me): RollCall {
                $rollCall = RollCall::create(['kind' => $data['kind'], 'started_by_id' => $me->id, 'started_at' => now()]);
                $rollCall->entries()->createMany($this->whoMayBeOnSite());

                return $rollCall;
            });
        } catch (UniqueConstraintViolationException) {
            // Another warden started one a moment ago: use theirs.
            return redirect()->route('roll-call.show', RollCall::whereNull('finished_at')->firstOrFail())->with('status', 'A roll call is already running.');
        }

        Notification::send(
            User::whoCan('roll_call.create')->reject(fn (User $user): bool => $user->id === $me->id),
            new DueDateReminder($rollCall->kind === 'real' ? 'Fire roll call: this is not a drill' : 'Fire drill roll call started', "Started by {$me->name}. Open it to tick people off at the assembly point.", route('roll-call.show', $rollCall, false)),
        );

        return redirect()->route('roll-call.show', $rollCall);
    }

    public function show(RollCall $rollCall): View
    {
        $rollCall->load(['entries.markedBy', 'startedBy']);

        return view('roll-call.show', [
            'rollCall' => $rollCall,
            'missing' => $rollCall->entries->whereNull('status')->groupBy('kind'),
            'safe' => $rollCall->entries->where('status', 'safe'),
            'absent' => $rollCall->entries->where('status', 'absent'),
        ]);
    }

    /**
     * A roll call on paper, for when phones are flat or there is no signal at
     * the assembly point: everyone on the list, with a box to tick.
     */
    public function print(RollCall $rollCall): View
    {
        $rollCall->load('startedBy');

        return view('roll-call.print', [
            'title' => RollCall::KINDS[$rollCall->kind].' roll call',
            'subtitle' => 'Started '.$rollCall->started_at->format('D j M Y, H:i').' by '.($rollCall->startedBy?->name ?? 'someone who has left').'.'.($rollCall->isOpen() ? '' : " Finished after {$rollCall->minutes()} min."),
            'groups' => $this->byKind($rollCall->entries()->orderBy('name')->get()),
            'withStatus' => true,
            'back' => route('roll-call.show', $rollCall),
        ]);
    }

    /**
     * Who may be on site right now, on paper, without starting a roll call:
     * for the fire box at reception or a warden without a phone.
     */
    public function sheet(): View
    {
        return view('roll-call.print', [
            'title' => 'Who may be on site',
            'subtitle' => 'Staff in the office or who haven’t said where they are today, and the visitors and contractors signed in.',
            'groups' => $this->byKind(collect($this->whoMayBeOnSite())->map(fn (array $row): RollCallEntry => new RollCallEntry($row))->sortBy('name')),
            'withStatus' => false,
            'back' => route('roll-call.index'),
        ]);
    }

    /**
     * Marks someone safe or not on site, or back to not accounted for.
     */
    public function mark(Request $request, RollCall $rollCall, RollCallEntry $entry): RedirectResponse
    {
        abort_unless($entry->roll_call_id === $rollCall->id, 404);
        abort_unless($rollCall->isOpen(), 409, 'This roll call has finished.');
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(RollCallEntry::STATUSES))]]);
        $status = $data['status'] ?? null;

        DB::connection($rollCall->getConnectionName())->transaction(function () use ($rollCall, $entry, $status): void {
            $this->lockWhileOpen($rollCall, 'This roll call has finished.');
            $entry->update(['status' => $status, 'marked_at' => $status ? now() : null, 'marked_by_id' => $status ? CurrentUser::get()->id : null]);
        });

        return redirect()->route('roll-call.show', $rollCall)->with('status', match ($status) {
            'safe' => "{$entry->name} is safe.",
            'absent' => "{$entry->name} isn’t on site.",
            default => "{$entry->name} is back on the missing list.",
        });
    }

    /**
     * Adds someone at the assembly point who wasn't on the list.
     */
    public function add(Request $request, RollCall $rollCall): RedirectResponse
    {
        abort_unless($rollCall->isOpen(), 409, 'This roll call has finished.');
        $data = $request->validateWithBag('add', ['name' => ['required', 'string', 'max:150'], 'detail' => ['nullable', 'string', 'max:200']]);

        DB::connection($rollCall->getConnectionName())->transaction(function () use ($rollCall, $data): void {
            $this->lockWhileOpen($rollCall, 'This roll call has finished.')->entries()->create([
                'kind' => 'other', 'name' => trim($data['name']), 'detail' => filled($data['detail'] ?? null) ? trim($data['detail']) : null,
                'status' => 'safe', 'marked_at' => now(), 'marked_by_id' => CurrentUser::get()->id,
            ]);
        });

        return redirect()->route('roll-call.show', $rollCall)->with('status', 'Added '.trim($data['name']).' as safe.');
    }

    public function finish(Request $request, RollCall $rollCall): RedirectResponse
    {
        abort_unless($rollCall->isOpen(), 409, 'This roll call has already finished.');
        $data = $request->validateWithBag('finish', ['notes' => ['nullable', 'string', 'max:1000']]);

        // Locked, so a second warden finishing at the same moment, or someone
        // ticked off just now, can't change what was counted.
        $missing = DB::connection($rollCall->getConnectionName())->transaction(function () use ($rollCall, $data): int {
            $current = $this->lockWhileOpen($rollCall, 'This roll call has already finished.');
            $current->update(['finished_at' => now(), 'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null]);

            return $current->entries()->whereNull('status')->count();
        });
        $rollCall->refresh();

        return redirect()->route('roll-call.show', $rollCall)->with('status', "Finished after {$rollCall->minutes()} min".($missing > 0 ? " with {$missing} not accounted for." : '. Everyone was accounted for.'));
    }

    /**
     * The roll call, locked, as long as nobody has finished it since this
     * request loaded it.
     */
    private function lockWhileOpen(RollCall $rollCall, string $finished): RollCall
    {
        $current = RollCall::whereKey($rollCall->id)->lockForUpdate()->firstOrFail();
        abort_unless($current->isOpen(), 409, $finished);

        return $current;
    }

    /**
     * Entries grouped in the order of RollCallEntry::KINDS.
     *
     * @param  Collection<int, RollCallEntry>  $entries
     * @return Collection<string, Collection<int, RollCallEntry>>
     */
    private function byKind(Collection $entries): Collection
    {
        $groups = $entries->groupBy('kind');

        return collect(RollCallEntry::KINDS)->keys()->filter(fn (string $kind): bool => $groups->has($kind))
            ->mapWithKeys(fn (string $kind): array => [$kind => $groups[$kind]->values()]);
    }

    /**
     * Everyone who may be on site: staff in the office or who haven't said
     * where they are today, visitors signed in and contractors signed in.
     *
     * @return list<array<string, mixed>>
     */
    private function whoMayBeOnSite(): array
    {
        $staff = WhereaboutsController::board(CarbonImmutable::today())
            ->whereIn('status', ['office', 'unknown'])
            ->map(fn (array $row): array => ['kind' => 'staff', 'user_id' => $row['user']->id, 'name' => $row['user']->name, 'detail' => $row['status'] === 'office' ? 'In the office' : 'Hasn’t said where they are today']);

        $visitors = Visitor::onSite()->with('host')->get()
            ->map(fn (Visitor $visitor): array => ['kind' => 'visitor', 'user_id' => null, 'name' => $visitor->name, 'detail' => collect([$visitor->company, $visitor->host ? 'visiting '.$visitor->host->name : null])->filter()->implode(', ') ?: null]);

        $contractors = ContractorVisit::onSite()->with('host')->get()
            ->map(fn (ContractorVisit $visit): array => ['kind' => 'contractor', 'user_id' => null, 'name' => $visit->contact_name.($visit->headcount > 1 ? ' + '.($visit->headcount - 1) : ''), 'detail' => collect([$visit->company, $visit->location])->filter()->implode(', ')]);

        return [...$staff->values()->all(), ...$visitors->all(), ...$contractors->all()];
    }
}
