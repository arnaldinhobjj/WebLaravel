<?php

namespace App\Http\Controllers;

use App\Models\Locker;
use App\Models\LockerBank;
use App\Models\User;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Lockers: banks of numbered lockers, who has each one, and which are free.
 */
class LockerController extends Controller
{
    public function index(Request $request): View
    {
        $term = trim((string) $request->string('q'));

        return view('lockers.index', [
            'banks' => LockerBank::withCount([
                'lockers',
                'lockers as held_count' => fn ($query) => $query->whereNotNull('user_id'),
                'lockers as broken_count' => fn ($query) => $query->where('out_of_order', true),
            ])->orderBy('name')->get(),
            'term' => $term,
            'found' => $term === '' ? null : Locker::with(['bank', 'holder'])->whereHas('holder', fn ($person) => $person->whereRaw('lower(name) like ? escape \'!\'', [Like::contains(mb_strtolower($term))]))->get(),
        ]);
    }

    public function storeBank(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique(LockerBank::class, 'name')],
            'location' => ['required', 'string', 'max:120'],
            'prefix' => ['required', 'string', 'max:6', 'regex:/^[A-Za-z0-9]+$/'],
            'count' => ['required', 'integer', 'min:1', 'max:'.LockerBank::MAX_LOCKERS],
        ], ['prefix.regex' => 'Use letters and numbers only, such as B or CR2.']);

        $bank = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data): LockerBank {
            $bank = LockerBank::create(['name' => $data['name'], 'location' => $data['location'], 'prefix' => mb_strtoupper($data['prefix'])]);
            $bank->lockers()->createMany(collect(range(1, (int) $data['count']))->map(fn (int $number): array => ['number' => $number])->all());

            return $bank;
        });

        return redirect()->route('lockers.show', $bank)->with('status', "Added {$bank->name} with {$data['count']} lockers.");
    }

    public function show(LockerBank $bank): View
    {
        return view('lockers.show', [
            'bank' => $bank,
            'lockers' => $bank->lockers()->with('holder')->get()->each->setRelation('bank', $bank),
            'people' => User::whereNotIn('id', Locker::whereNotNull('user_id')->select('user_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function assign(Request $request, Locker $locker): RedirectResponse
    {
        $data = $request->validate(['user_id' => ['required', 'integer', Rule::exists(User::class, 'id')]], ['user_id.required' => 'Choose who gets it.']);
        abort_unless($locker->isFree(), 422, 'That locker isn’t free.');

        $already = Locker::with('bank')->where('user_id', $data['user_id'])->first();
        if ($already !== null) {
            throw ValidationException::withMessages(['user_id' => "They already have locker {$already->label()}. Release it first."]);
        }

        $assigned = Locker::whereKey($locker->id)->whereNull('user_id')->where('out_of_order', false)
            ->update(['user_id' => $data['user_id'], 'assigned_on' => today()->toDateString(), 'updated_at' => now()]);
        abort_if($assigned === 0, 422, 'That locker isn’t free.');
        $locker->refresh();

        return back()->with('status', "Gave locker {$locker->label()} to {$locker->holder->name}.");
    }

    public function release(Locker $locker): RedirectResponse
    {
        $holder = $locker->holder;
        $locker->update(['user_id' => null, 'assigned_on' => null]);

        return back()->with('status', "Locker {$locker->label()} is free".($holder ? " ({$holder->name} handed it back)." : '.'));
    }

    /**
     * Out of order, with what is wrong, or fixed again.
     */
    public function repair(Request $request, Locker $locker): RedirectResponse
    {
        if ($locker->out_of_order) {
            $locker->update(['out_of_order' => false, 'note' => null]);

            return back()->with('status', "Locker {$locker->label()} is working again.");
        }

        abort_if($locker->user_id !== null, 422, 'Release the locker before marking it out of order.');
        $data = $request->validate(['note' => ['required', 'string', 'max:200']], ['note.required' => 'Say what is wrong with it.']);
        $broken = Locker::whereKey($locker->id)->whereNull('user_id')->update(['out_of_order' => true, 'note' => $data['note'], 'updated_at' => now()]);
        abort_if($broken === 0, 422, 'Release the locker before marking it out of order.');

        return back()->with('status', "Marked locker {$locker->label()} out of order.");
    }

    public function destroyBank(LockerBank $bank): RedirectResponse
    {
        DB::connection($bank->getConnectionName())->transaction(function () use ($bank): void {
            $lockers = Locker::where('locker_bank_id', $bank->id)->lockForUpdate()->get(['id', 'user_id']);
            abort_if($lockers->whereNotNull('user_id')->isNotEmpty(), 422, 'Release every locker in the bank first.');
            $bank->delete();
        });

        return redirect()->route('lockers.index')->with('status', "Removed {$bank->name}.");
    }
}
