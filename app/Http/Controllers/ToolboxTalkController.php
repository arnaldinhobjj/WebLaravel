<?php

namespace App\Http\Controllers;

use App\Models\ToolboxTalk;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Toolbox talks: short safety talks and who heard them.
 */
class ToolboxTalkController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $search = trim((string) $request->query('q', ''));
        $mine = $request->query('show') === 'mine';

        return view('toolbox-talks.index', [
            'talks' => ToolboxTalk::with('givenBy')->withCount('attendees')
                ->when($mine, fn (Builder $query) => $query->whereHas('attendees', fn (Builder $attendee) => $attendee->whereKey($me->id)))
                ->when($search !== '', fn (Builder $query) => $query->whereRaw('lower(topic) like ? escape \'!\'', [Like::contains(mb_strtolower($search))]))
                ->orderByDesc('given_on')->orderByDesc('id')->paginate(25)->withQueryString(),
            'mine' => $mine,
            'search' => $search,
            'heardThisYear' => ToolboxTalk::whereHas('attendees', fn (Builder $attendee) => $attendee->whereKey($me->id))
                ->whereDate('given_on', '>=', today()->startOfYear())->count(),
        ]);
    }

    public function create(): View
    {
        return view('toolbox-talks.form', ['talk' => new ToolboxTalk(['given_on' => today(), 'given_by_id' => CurrentUser::get()->id]), 'people' => User::orderBy('name')->get(['id', 'name'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'topic' => ['required', 'string', 'max:160'],
            'given_on' => ['required', 'date', 'before_or_equal:today'],
            'given_by_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'attendees' => ['required', 'array', 'min:1'],
            'attendees.*' => ['integer', Rule::exists(User::class, 'id')],
        ], [
            'given_on.before_or_equal' => 'Record talks once they have been given.',
            'attendees.required' => 'Tick who heard the talk.',
        ]);

        $talk = DB::connection((new ToolboxTalk)->getConnectionName())->transaction(function () use ($data): ToolboxTalk {
            $talk = ToolboxTalk::create(collect($data)->except('attendees')->all() + ['user_id' => CurrentUser::get()->id]);
            $talk->attendees()->sync($data['attendees']);

            return $talk;
        });

        return redirect()->route('toolbox-talks.show', $talk)->with('status', 'Talk recorded for '.count($data['attendees']).' '.str('person')->plural(count($data['attendees'])).'.');
    }

    public function show(ToolboxTalk $talk): View
    {
        return view('toolbox-talks.show', ['talk' => $talk->load(['givenBy', 'attendees'])]);
    }

    /**
     * Whoever recorded the talk, or anyone who edits toolbox talks.
     */
    public function destroy(ToolboxTalk $talk): RedirectResponse
    {
        $me = CurrentUser::get();
        abort_unless($talk->user_id === $me->id || $me->can('toolbox_talks.edit'), 403);
        $talk->delete();

        return redirect()->route('toolbox-talks.index')->with('status', "Removed “{$talk->topic}”.");
    }
}
