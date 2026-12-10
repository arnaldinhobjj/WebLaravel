<?php

namespace App\Http\Controllers;

use App\Models\ExpenseClaim;
use App\Models\MileageJourney;
use App\Models\PurchaseOrder;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Mileage: someone logs a business journey in their own vehicle and it is
 * claimed as an expense at the HMRC approved rate, then approved in the
 * Approvals inbox like any other expense.
 */
class MileageController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $current = MileageJourney::taxYearStart(today());
        $year = (int) $request->query('year', (string) $current->year);
        $start = $year >= 2000 && $year <= $current->year ? CarbonImmutable::create($year, 4, 6) : $current;

        $journeys = MileageJourney::where('user_id', $me->id)->with('claim')->inTaxYear($start)
            ->latest('travelled_on')->latest('id')->get();
        $counted = $journeys->filter(fn (MileageJourney $journey): bool => in_array($journey->claim->status, ['pending', 'approved'], true));
        $carMiles = $counted->where('vehicle', 'car')->sum('miles');

        return view('mileage.index', [
            'journeys' => $journeys,
            'start' => $start,
            'years' => range($current->year, max($current->year - 5, 2000)),
            'carMiles' => $carMiles,
            'fullRateLeft' => MileageJourney::fullRateMilesLeft($me->id, $start),
            'approvedCents' => $counted->filter(fn (MileageJourney $journey): bool => $journey->claim->status === 'approved')->sum(fn (MileageJourney $journey): int => $journey->claim->amount_cents),
            'pendingCents' => $counted->filter(fn (MileageJourney $journey): bool => $journey->claim->status === 'pending')->sum(fn (MileageJourney $journey): int => $journey->claim->amount_cents),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $me = CurrentUser::get();
        $data = $request->validate([
            'travelled_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(ExpenseClaim::CLAIM_WITHIN_DAYS)->toDateString()],
            'from_place' => ['required', 'string', 'max:120'],
            'to_place' => ['required', 'string', 'max:120'],
            'is_return' => ['boolean'],
            'purpose' => ['required', 'string', 'max:150'],
            'vehicle' => ['required', Rule::in(array_keys(MileageJourney::VEHICLES))],
            'miles' => ['required', 'decimal:0,1', 'min:0.1', 'max:'.MileageJourney::MAX_MILES],
            'passengers' => ['nullable', 'integer', 'min:0', 'max:'.MileageJourney::MAX_PASSENGERS],
        ], [
            'travelled_on.before_or_equal' => 'Claim a journey once you have made it.',
            'travelled_on.after_or_equal' => 'Mileage has to be claimed within '.ExpenseClaim::CLAIM_WITHIN_DAYS.' days.',
            'miles.decimal' => 'Enter the miles to one decimal place at most, such as 12.5.',
            'miles.max' => 'That’s more than '.number_format(MileageJourney::MAX_MILES).' miles. Split a long trip into its journeys.',
            'purpose.required' => 'Say what the journey was for.',
        ]);

        $isReturn = $request->boolean('is_return');
        $miles = round((float) $data['miles'] * ($isReturn ? 2 : 1), 1);
        $passengers = $data['vehicle'] === 'car' ? (int) ($data['passengers'] ?? 0) : 0;

        $journey = DB::connection((new MileageJourney)->getConnectionName())->transaction(function () use ($me, $data, $isReturn, $miles, $passengers): MileageJourney {
            MileageJourney::lockClaimant($me->id);
            $price = MileageJourney::price($data['vehicle'], $miles, $passengers, MileageJourney::fullRateMilesLeft($me->id, CarbonImmutable::parse($data['travelled_on'])));
            $route = "{$data['from_place']} to {$data['to_place']}".($isReturn ? ' and back' : '');
            $claim = ExpenseClaim::create([
                'user_id' => $me->id, 'status' => 'pending', 'spent_on' => $data['travelled_on'], 'category' => 'mileage',
                'amount_cents' => $price['pence'],
                'description' => Str::limit("{$route}: {$data['purpose']}", 200, '…'),
            ]);

            return MileageJourney::create([
                'user_id' => $me->id, 'expense_claim_id' => $claim->id, 'travelled_on' => $data['travelled_on'],
                'from_place' => $data['from_place'], 'to_place' => $data['to_place'], 'is_return' => $isReturn,
                'purpose' => $data['purpose'], 'vehicle' => $data['vehicle'], 'miles' => $miles, 'passengers' => $passengers,
                'full_rate_miles' => $price['full'], 'reduced_rate_miles' => $price['reduced'],
            ]);
        });

        $amount = PurchaseOrder::money($journey->claim->amount_cents);

        return redirect()->route('mileage.index')->with('status', "Claimed {$amount} for ".MileageJourney::miles($miles)." ({$journey->breakdown()}). It now waits for approval.");
    }
}
