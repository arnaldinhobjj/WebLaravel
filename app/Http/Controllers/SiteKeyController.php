<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\KeyIssue;
use App\Models\SiteKey;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The key register: which physical keys there are, what they open, and who
 * has a copy right now.
 */
class SiteKeyController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), SiteKey::TABS) ? $chosen : 'all';
        $term = trim((string) $request->string('q'));

        $filtered = fn (): Builder => SiteKey::query()->when($term !== '', function (Builder $query) use ($term): void {
            $like = Like::contains(mb_strtolower($term));
            $query->where(fn (Builder $match) => $match->whereRaw('lower(code) like ? escape \'!\'', [$like])->orWhereRaw('lower(opens) like ? escape \'!\'', [$like])
                ->orWhereHas('out.holder', fn (Builder $holder) => $holder->whereRaw('lower(name) like ? escape \'!\'', [$like])));
        });

        return view('keys.index', [
            'keys' => $filtered()->inTab($tab, $me)->with(['building', 'out.holder'])->orderBy('code')->get(),
            'counts' => collect(SiteKey::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key, $me)->count()),
            'tab' => $tab,
            'term' => $term,
        ]);
    }

    public function create(): View
    {
        return view('keys.form', ['key' => new SiteKey(['copies' => 1]), 'buildings' => $this->buildings()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $key = SiteKey::create($this->validated($request));

        return redirect()->route('keys.show', $key)->with('status', "Added {$key->code}.");
    }

    public function show(SiteKey $key): View
    {
        $key->load(['building', 'out.holder']);

        return view('keys.show', [
            'key' => $key,
            'history' => $key->issues()->whereNotNull('returned_at')->with(['holder', 'issuedBy', 'receivedBy'])->limit(50)->get(),
            'people' => CurrentUser::get()->can('keys.edit') && $key->available() > 0 ? User::orderBy('name')->get(['id', 'name']) : null,
        ]);
    }

    public function edit(SiteKey $key): View
    {
        return view('keys.form', ['key' => $key, 'buildings' => $this->buildings()]);
    }

    public function update(Request $request, SiteKey $key): RedirectResponse
    {
        $data = $this->validated($request, $key);
        if ($data['copies'] < ($out = $key->out()->count())) {
            return back()->withInput()->withErrors(['copies' => "{$out} copies are out, so there are at least {$out}."]);
        }
        $key->update($data);

        return redirect()->route('keys.show', $key)->with('status', 'Saved.');
    }

    /**
     * Removes a key whose copies are all back.
     */
    public function destroy(SiteKey $key): RedirectResponse
    {
        if ($key->out()->exists()) {
            return back()->with('status', "{$key->code} is still out. Take every copy back first.");
        }
        $key->delete();

        return redirect()->route('keys.index')->with('status', "Removed {$key->code}.");
    }

    public function issue(Request $request, SiteKey $key): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'due_back_on' => ['nullable', 'date', 'after_or_equal:today'],
            'purpose' => ['nullable', 'string', 'max:200'],
        ], ['due_back_on.after_or_equal' => 'The date it comes back can’t be in the past.']);

        $holder = User::findOrFail($data['user_id']);
        DB::connection($key->getConnectionName())->transaction(function () use ($key, $holder, $data): void {
            $key->newQuery()->whereKey($key->id)->lockForUpdate()->first();
            $key->issueTo($holder, CurrentUser::get(), $data['due_back_on'] ?? null, $data['purpose'] ?? null);
        });

        return redirect()->route('keys.show', $key)->with('status', "Gave {$key->code} to {$holder->name}.");
    }

    public function return(SiteKey $key, KeyIssue $issue): RedirectResponse
    {
        abort_unless($issue->site_key_id === $key->id, 404);
        if ($issue->returned_at !== null) {
            return back()->with('status', 'That copy is already back.');
        }
        // A second click doesn't change who took it back, or when.
        if (KeyIssue::whereKey($issue->id)->whereNull('returned_at')->update(['returned_at' => now(), 'received_by_id' => CurrentUser::get()->id, 'updated_at' => now()]) === 0) {
            return back()->with('status', 'That copy is already back.');
        }

        return redirect()->route('keys.show', $key)->with('status', "{$key->code} is back from {$issue->holder->name}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SiteKey $key = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique(SiteKey::class, 'code')->ignore($key)],
            'opens' => ['required', 'string', 'max:160'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'copies' => ['required', 'integer', 'min:1', 'max:'.SiteKey::MAX_COPIES],
            'restricted' => ['boolean'],
            'kept_in' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        return ['code' => mb_strtoupper(trim($data['code'])), 'restricted' => (bool) ($data['restricted'] ?? false)] + $data;
    }

    /**
     * @return Collection<int, Building>
     */
    private function buildings(): Collection
    {
        return Building::orderBy('name')->get(['id', 'name', 'code']);
    }
}
