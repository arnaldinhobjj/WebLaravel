<?php

namespace App\Http\Controllers;

use App\Models\AccessCredential;
use App\Models\Building;
use App\Models\User;
use App\Models\Visitor;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Access control: who holds which badge, key or fob, what it opens, which
 * are running out, and which expired ones still need collecting.
 */
class AccessController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), AccessCredential::TABS) ? $chosen : 'active';
        $filters = [
            'kind' => array_key_exists($kind = (string) $request->string('kind'), AccessCredential::KINDS) ? $kind : '',
            'q' => trim((string) $request->string('q')),
        ];

        $filtered = fn (): Builder => AccessCredential::query()
            ->when($filters['kind'] !== '', fn (Builder $query) => $query->where('kind', $filters['kind']))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(number) like ? escape \'!\'', [$like])
                    ->orWhereIn('user_id', User::whereRaw('lower(name) like ? escape \'!\'', [$like])->select('id')));
            });

        return view('access.index', [
            'credentials' => $filtered()->inTab($tab)->with(['holder', 'buildings'])
                ->orderByRaw('case when expires_on is null then 1 else 0 end')->orderBy('expires_on')->orderBy('number')
                ->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(AccessCredential::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key)->count()),
            'tab' => $tab,
            'filters' => $filters,
            'visitorBadges' => $me->can('visitors.view') ? Visitor::onSite()->whereNotNull('badge')->orderBy('badge')->get(['id', 'name', 'company', 'badge', 'arrived_at']) : null,
        ]);
    }

    public function create(Request $request): View
    {
        $credential = new AccessCredential([
            'kind' => 'badge',
            'issued_on' => today(),
            'user_id' => ctype_digit($user = (string) $request->string('user')) ? (int) $user : null,
        ]);

        return view('access.form', $this->formData($credential));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $credential = AccessCredential::create(collect($data)->except('building_ids')->all() + ['issued_by_id' => CurrentUser::get()->id]);
        $credential->buildings()->sync($data['all_buildings'] ? [] : ($data['building_ids'] ?? []));

        return redirect()->route('access.index')->with('status', AccessCredential::KINDS[$credential->kind]." {$credential->number} issued to {$credential->holder->name}.");
    }

    public function edit(AccessCredential $credential): View
    {
        return view('access.form', $this->formData($credential->load('buildings')));
    }

    public function update(Request $request, AccessCredential $credential): RedirectResponse
    {
        $data = $this->validated($request, $credential);

        $credential->update(collect($data)->except('building_ids')->all());
        $credential->buildings()->sync($data['all_buildings'] ? [] : ($data['building_ids'] ?? []));

        return redirect()->route('access.index')->with('status', 'Saved.');
    }

    /**
     * Records that it came back, or was reported lost, on a day.
     */
    public function close(Request $request, AccessCredential $credential): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(['returned', 'lost'])],
            'on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$credential->issued_on->toDateString()],
        ]);
        abort_if($credential->returned_on !== null || $credential->lost_on !== null, 422, 'This one is already returned or lost.');

        $on = isset($data['on']) ? Carbon::createFromFormat('!Y-m-d', $data['on']) : today();
        $credential->update([$data['outcome'] === 'returned' ? 'returned_on' : 'lost_on' => $on]);

        $what = AccessCredential::KINDS[$credential->kind]." {$credential->number}";

        return back()->with('status', $data['outcome'] === 'returned' ? "{$what} returned." : "{$what} recorded as lost. Make sure it no longer opens anything.");
    }

    public function destroy(AccessCredential $credential): RedirectResponse
    {
        $credential->delete();

        return redirect()->route('access.index')->with('status', "Deleted {$credential->number}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?AccessCredential $credential = null): array
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'kind' => ['required', Rule::in(array_keys(AccessCredential::KINDS))],
            'number' => ['required', 'string', 'max:50',
                Rule::unique(AccessCredential::class, 'number')
                    ->where(fn ($query) => $query->where('kind', $request->string('kind'))->whereNull('returned_on')->whereNull('lost_on'))
                    ->ignore($credential)],
            'all_buildings' => ['nullable', 'boolean'],
            'building_ids' => ['nullable', 'array', 'max:100'],
            'building_ids.*' => ['integer', 'distinct', Rule::exists(Building::class, 'id')],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issued_on'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['number.unique' => 'Someone already holds this number.']);

        $data['all_buildings'] = (bool) ($data['all_buildings'] ?? false);
        $data['expires_on'] ??= null;
        $data['note'] ??= null;

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(AccessCredential $credential): array
    {
        return [
            'credential' => $credential,
            'people' => User::orderBy('name')->get(['id', 'name']),
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ];
    }
}
