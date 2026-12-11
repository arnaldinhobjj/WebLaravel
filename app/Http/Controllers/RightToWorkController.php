<?php

namespace App\Http\Controllers;

use App\Models\RightToWorkCheck;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Right-to-work checks: one on file for everyone, and a follow-up before
 * any time-limited permission runs out. For HR only.
 */
class RightToWorkController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'Everyone'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $people = User::with('lastRightToWorkCheck')
            ->when($search !== '', fn ($query) => $query->whereRaw('lower(name) like ? escape \'!\'', [Like::contains(mb_strtolower($search))]))
            ->orderBy('name')->get(['id', 'name', 'job_title', 'started_on']);
        $counts = $people->countBy(fn (User $person): string => self::statusOf($person));
        if ($tab === 'attention') {
            $order = ['expired' => 0, 'missing' => 1, 'due' => 2];
            $people = $people->filter(fn (User $person): bool => self::statusOf($person) !== 'ok')
                ->sortBy(fn (User $person): string => $order[self::statusOf($person)].($person->lastRightToWorkCheck?->expires_on?->format('Ymd') ?? '').$person->name)->values();
        }

        return view('right-to-work.index', ['tab' => $tab, 'search' => $search, 'people' => $people, 'counts' => $counts]);
    }

    public function show(User $person): View
    {
        return view('right-to-work.show', [
            'person' => $person->load('lastRightToWorkCheck'),
            'checks' => RightToWorkCheck::whereBelongsTo($person)->with('checkedBy')->orderByDesc('checked_on')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request, User $person): RedirectResponse
    {
        $data = $request->validateWithBag('check', [
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(RightToWorkCheck::METHODS))],
            'document' => ['required', Rule::in(array_keys(RightToWorkCheck::DOCUMENTS))],
            'permission' => ['required', Rule::in(['unlimited', 'time_limited'])],
            'expires_on' => ['nullable', 'date', 'after:checked_on', 'required_if:permission,time_limited', Rule::prohibitedIf($request->input('permission') === 'unlimited')],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'expires_on.required_if' => 'Give the date their permission to work runs out.',
            'expires_on.after' => 'Their permission has to run past the check.',
            'expires_on.prohibited' => 'Leave the end date blank for a permission with no time limit.',
        ]);

        $check = RightToWorkCheck::create([
            'user_id' => $person->id, 'checked_on' => $data['checked_on'], 'method' => $data['method'], 'document' => $data['document'],
            'expires_on' => $data['expires_on'] ?? null, 'notes' => $data['notes'] ?? null, 'checked_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('right-to-work.show', $person)->with('status', $check->expires_on
            ? "Check recorded. Do a follow-up check before {$check->expires_on->format('j M Y')}."
            : 'Check recorded. No follow-up needed.');
    }

    /**
     * missing (no check on file), expired, due or ok.
     */
    public static function statusOf(User $person): string
    {
        return $person->lastRightToWorkCheck?->status() ?? 'missing';
    }
}
