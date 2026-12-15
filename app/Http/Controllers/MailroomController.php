<?php

namespace App\Http\Controllers;

use App\Models\Parcel;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The mailroom: reception logs what arrives for whom, the person gets a bell
 * notification, and reception records who collected it.
 */
class MailroomController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Parcel::TABS) ? $chosen : 'waiting';
        $term = trim((string) $request->string('q'));
        $filtered = fn (): Builder => Parcel::query()->when($term !== '', function (Builder $query) use ($term) {
            $like = Like::contains(mb_strtolower($term));
            $query->where(fn (Builder $match) => $match
                ->whereHas('recipient', fn (Builder $person) => $person->whereRaw('lower(name) like ? escape \'!\'', [$like]))
                ->orWhereRaw('lower(tracking) like ? escape \'!\'', [$like])
                ->orWhereRaw('lower(sender) like ? escape \'!\'', [$like]));
        });

        return view('mailroom.index', [
            'parcels' => $filtered()->inTab($tab)->with(['recipient', 'handedOverBy'])
                ->when($tab === 'waiting', fn (Builder $query) => $query->orderBy('received_at'), fn (Builder $query) => $query->latest('collected_at'))
                ->paginate(50)->withQueryString(),
            'counts' => collect(Parcel::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'term' => $term,
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * What has arrived for the person looking. Anyone can see their own.
     */
    public function mine(): View
    {
        $mine = fn () => Parcel::where('user_id', CurrentUser::get()->id);

        return view('mailroom.mine', [
            'waiting' => $mine()->whereNull('collected_at')->latest('received_at')->get(),
            'collected' => $mine()->whereNotNull('collected_at')->latest('received_at')->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'size' => ['required', Rule::in(array_keys(Parcel::SIZES))],
            'carrier' => ['nullable', 'string', 'max:60'],
            'tracking' => ['nullable', 'string', 'max:80'],
            'sender' => ['nullable', 'string', 'max:120'],
            'shelf' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['user_id.required' => 'Choose who it is for.']);

        $parcel = Parcel::create($data + ['received_at' => now(), 'received_by_id' => CurrentUser::get()->id]);
        $parcel->recipient->notify(new DueDateReminder(
            ($parcel->size === 'letter' ? 'A letter' : 'A parcel').' has arrived for you',
            collect([$parcel->label(), $parcel->shelf ? "Shelf {$parcel->shelf}" : null, 'Collect it from reception'])->filter()->implode(' · '),
            route('mailroom.mine', [], false),
        ));

        return redirect()->route('mailroom.index')->with('status', "Logged a {$parcel->sizeLabel()} for {$parcel->recipient->name} and let them know.");
    }

    public function collect(Request $request, Parcel $parcel): RedirectResponse
    {
        abort_if($parcel->collected_at !== null, 422, 'That has already been collected.');
        $data = $request->validate(['collected_by' => ['nullable', 'string', 'max:120']]);

        // A second click doesn't change who collected it, or when.
        $changes = [
            'collected_at' => now(),
            'collected_by' => trim((string) ($data['collected_by'] ?? '')) ?: $parcel->recipient->name,
            'handed_over_by_id' => CurrentUser::get()->id,
        ];
        abort_if(Parcel::whereKey($parcel->id)->whereNull('collected_at')->update([...$changes, 'updated_at' => now()]) === 0, 422, 'That has already been collected.');
        $parcel->forceFill($changes)->syncOriginal();

        return back()->with('status', "Handed {$parcel->recipient->name}’s {$parcel->sizeLabel()} to {$parcel->collected_by}.");
    }

    public function destroy(Parcel $parcel): RedirectResponse
    {
        $parcel->delete();

        return back()->with('status', "Removed the {$parcel->sizeLabel()} for {$parcel->recipient->name}.");
    }
}
