<?php

namespace App\Http\Controllers;

use App\Models\ParkingPermit;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Parking permits: which vehicle may park where, for whom and until when.
 */
class ParkingPermitController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('tab'), ParkingPermit::TABS) ? $request->query('tab') : 'valid';
        $term = trim((string) $request->string('q'));
        $registration = ParkingPermit::normaliseRegistration($term);

        $search = fn (Builder $query) => $query->when($term !== '', function (Builder $query) use ($term, $registration): void {
            $like = Like::contains(mb_strtolower($term));
            $query->where(fn (Builder $match) => $match
                ->when($registration !== '', fn (Builder $byRegistration) => $byRegistration->whereRaw('registration like ? escape \'!\'', [Like::contains($registration)]))
                ->orWhereRaw('lower(holder_name) like ? escape \'!\'', [$like])
                ->orWhereHas('holder', fn (Builder $holder) => $holder->whereRaw('lower(name) like ? escape \'!\'', [$like])));
        });

        return view('parking.index', [
            'tab' => $tab,
            'term' => $term,
            'counts' => collect(ParkingPermit::TABS)->map(fn (string $label, string $key): int => ParkingPermit::inTab($key)->tap($search)->count())->all(),
            'permits' => ParkingPermit::inTab($tab)->tap($search)->with(['holder', 'revokedBy'])->orderBy('registration')->paginate(50)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('parking.form', ['permit' => new ParkingPermit(['car_park' => 'main', 'valid_from' => today(), 'valid_until' => today()->addYear()]), 'people' => $this->people()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $permit = ParkingPermit::create($this->validated($request, null) + ['issued_by_id' => CurrentUser::get()->id]);

        return redirect()->route('parking.index', ['q' => $permit->registration])->with('status', "Issued a permit for {$permit->registration}.");
    }

    public function edit(ParkingPermit $permit): View
    {
        return view('parking.form', ['permit' => $permit, 'people' => $this->people()]);
    }

    public function update(Request $request, ParkingPermit $permit): RedirectResponse
    {
        abort_if($permit->revoked_at !== null, 403);
        $permit->update($this->validated($request, $permit));

        return redirect()->route('parking.index', ['q' => $permit->registration])->with('status', "Saved the permit for {$permit->registration}.");
    }

    public function revoke(Request $request, ParkingPermit $permit): RedirectResponse
    {
        abort_if($permit->revoked_at !== null, 403);
        $data = $request->validate(['revoke_reason' => ['required', 'string', 'max:200']], ['revoke_reason.required' => 'Say why it is revoked.']);
        $permit->update(['revoked_at' => now(), 'revoked_by_id' => CurrentUser::get()->id, 'revoke_reason' => $data['revoke_reason']]);

        return redirect()->route('parking.index')->with('status', "Revoked the permit for {$permit->registration}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?ParkingPermit $permit): array
    {
        $request->merge(['registration' => ParkingPermit::normaliseRegistration((string) $request->input('registration'))]);
        $data = $request->validate([
            'registration' => ['required', 'string', 'min:2', 'max:12'],
            'vehicle' => ['nullable', 'string', 'max:60'],
            'user_id' => ['nullable', 'required_without:holder_name', 'integer', Rule::exists(User::class, 'id')],
            'holder_name' => ['nullable', 'string', 'max:120'],
            'car_park' => ['required', Rule::in(array_keys(ParkingPermit::CAR_PARKS))],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after_or_equal:valid_from'],
        ], [
            'user_id.required_without' => 'Choose a person, or type the name of a visitor or contractor.',
            'valid_until.after_or_equal' => 'It has to end on or after the day it starts.',
        ]);

        $overlapping = ParkingPermit::where('registration', $data['registration'])->whereNull('revoked_at')
            ->whereDate('valid_from', '<=', $data['valid_until'])->whereDate('valid_until', '>=', $data['valid_from'])
            ->when($permit !== null, fn (Builder $query) => $query->whereKeyNot($permit->id))->first();
        if ($overlapping !== null) {
            throw ValidationException::withMessages(['registration' => "{$data['registration']} already has a permit until {$overlapping->valid_until->format('j M Y')}."]);
        }

        if (! empty($data['user_id'])) {
            $data['holder_name'] = null;
        }

        return $data;
    }

    /**
     * @return Collection<int, User>
     */
    private function people(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
