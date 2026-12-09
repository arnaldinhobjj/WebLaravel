<?php

namespace App\Http\Controllers;

use App\Models\FirstAidKit;
use App\Models\FirstAidTreatment;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * First aid: the treatment log, and the monthly check of each kit.
 */
class FirstAidController extends Controller
{
    public function index(): View
    {
        $kits = FirstAidKit::with('latestCheck.user')->orderBy('name')->get();

        return view('first-aid.index', [
            'kits' => $kits->sortByDesc(fn (FirstAidKit $kit): bool => $kit->needsAttention())->values(),
            'treatments' => FirstAidTreatment::with(['person', 'treatedBy'])->latest('occurred_at')->latest('id')->paginate(30),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeTreatment(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'user_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'patient_name' => ['nullable', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:120'],
            'injury' => ['required', 'string', 'max:200'],
            'treatment' => ['required', 'string', 'max:300'],
            'outcome' => ['required', Rule::in(array_keys(FirstAidTreatment::OUTCOMES))],
        ], ['occurred_at.before_or_equal' => 'Record first aid once it has been given.']);

        if (empty($data['user_id']) && trim((string) ($data['patient_name'] ?? '')) === '') {
            throw ValidationException::withMessages(['user_id' => 'Choose who was treated, or type a visitor’s name.']);
        }
        if (! empty($data['user_id'])) {
            $data['patient_name'] = null;
        }

        $treatment = FirstAidTreatment::create($data + ['treated_by_id' => CurrentUser::get()->id]);
        $status = "Recorded first aid for {$treatment->patient()}.";
        if ($treatment->isSerious()) {
            $status .= ' They went to hospital, so report it as an incident too.';
        }

        return redirect()->route('first-aid.index')->with('status', $status)->with('reportIncident', $treatment->isSerious());
    }

    public function destroyTreatment(FirstAidTreatment $treatment): RedirectResponse
    {
        $treatment->delete();

        return back()->with('status', "Removed the first aid record for {$treatment->patient()}.");
    }

    public function storeKit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'location' => ['required', 'string', 'max:120'],
        ]);
        $kit = FirstAidKit::create($data);

        return back()->with('status', "Added {$kit->name}. Check it to start its monthly clock.");
    }

    public function checkKit(Request $request, FirstAidKit $kit): RedirectResponse
    {
        $data = $request->validate([
            'fully_stocked' => ['required', 'boolean'],
            'note' => ['nullable', 'required_if:fully_stocked,0', 'string', 'max:200'],
        ], ['note.required_if' => 'Say what is missing.']);

        $kit->checks()->create($data + ['checked_at' => now(), 'user_id' => CurrentUser::get()->id]);

        return back()->with('status', $data['fully_stocked']
            ? "Checked {$kit->name}. Next check by ".today()->addDays(FirstAidKit::CHECK_EVERY_DAYS)->format('j M').'.'
            : "Noted that {$kit->name} is short: {$data['note']}.");
    }

    public function destroyKit(FirstAidKit $kit): RedirectResponse
    {
        $kit->delete();

        return back()->with('status', "Removed {$kit->name}.");
    }
}
