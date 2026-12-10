<?php

namespace App\Http\Controllers;

use App\Models\DrivingLicenceCheck;
use App\Models\User;
use App\Models\VehicleBooking;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Driving licence checks for everyone who drives for work: anyone with a
 * check on file, and anyone who has booked a pool vehicle lately.
 */
class DrivingLicenceController extends Controller
{
    /** Pool bookings this many days back, or any time ahead, make someone a driver. */
    public const RECENT_BOOKING_DAYS = 90;

    public function index(Request $request): View|RedirectResponse
    {
        if ($request->filled('person')) {
            return redirect()->route('driving-licences.show', User::findOrFail((int) $request->query('person')));
        }

        $drivers = self::drivers();
        $order = ['invalid' => 0, 'expired' => 1, 'missing' => 2, 'overdue' => 3, 'due' => 4, 'ok' => 5];

        return view('driving-licences.index', [
            'drivers' => $drivers->sortBy(fn (User $driver): string => $order[self::statusOf($driver)].$driver->name)->values(),
            'counts' => $drivers->countBy(fn (User $driver): string => self::statusOf($driver)),
            'people' => CurrentUser::get()->can('driving_licences.edit') ? User::whereNotIn('id', $drivers->modelKeys())->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function show(User $person): View
    {
        return view('driving-licences.show', [
            'person' => $person->load('lastDrivingLicenceCheck'),
            'checks' => DrivingLicenceCheck::whereBelongsTo($person)->with('checkedBy')->orderByDesc('checked_on')->orderByDesc('id')->get(),
        ]);
    }

    public function store(Request $request, User $person): RedirectResponse
    {
        $data = $request->validateWithBag('check', [
            'checked_on' => ['required', 'date', 'before_or_equal:today'],
            'result' => ['required', Rule::in(['valid', 'invalid'])],
            'categories' => ['required', 'string', 'max:60'],
            'points' => ['required', 'integer', 'min:0', 'max:99'],
            'licence_expires_on' => ['nullable', 'date', Rule::when($request->input('result') === 'valid', 'after:checked_on')],
            'notes' => ['nullable', 'string', 'max:300', 'required_if:result,invalid'],
        ], [
            'checked_on.before_or_equal' => 'The check can’t be in the future.',
            'categories.required' => 'List what they may drive, e.g. B, BE.',
            'licence_expires_on.after' => 'A photocard that has run out isn’t valid: record the check as not valid instead.',
            'notes.required_if' => 'Say why they can’t drive, e.g. disqualified until a date.',
        ]);

        $check = DrivingLicenceCheck::create([
            'user_id' => $person->id, 'checked_on' => $data['checked_on'], 'valid' => $data['result'] === 'valid',
            'categories' => mb_strtoupper(trim($data['categories'])), 'points' => (int) $data['points'],
            'licence_expires_on' => $data['licence_expires_on'] ?? null, 'notes' => $data['notes'] ?? null, 'checked_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('driving-licences.show', $person)->with('status', $check->valid
            ? "Check recorded. Next one due {$check->nextCheckOn()->format('j M Y')}".($check->points >= DrivingLicenceCheck::HIGH_POINTS ? ', sooner because of their points.' : '.')
            : "{$person->name} must not drive for work until a check shows a valid licence.");
    }

    /**
     * missing, invalid, expired, overdue, due or ok.
     */
    public static function statusOf(User $person): string
    {
        return $person->lastDrivingLicenceCheck?->status() ?? 'missing';
    }

    /**
     * People who drive for work: anyone who booked a pool vehicle recently
     * or already has a check on file.
     *
     * @return Collection<int, User>
     */
    public static function drivers(): Collection
    {
        $bookers = VehicleBooking::where('ends_at', '>=', now()->subDays(self::RECENT_BOOKING_DAYS))->distinct()->pluck('user_id');
        $checked = DrivingLicenceCheck::distinct()->pluck('user_id');

        return User::with('lastDrivingLicenceCheck')->whereIn('id', $bookers->merge($checked)->unique())->orderBy('name')->get(['id', 'name', 'job_title']);
    }
}
