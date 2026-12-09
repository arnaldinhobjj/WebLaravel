<?php

namespace App\Http\Controllers;

use App\Models\PettyCashEntry;
use App\Models\PettyCashTin;
use App\Models\PurchaseOrder;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Files\FileStore;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Petty cash tins: what was spent (with its receipt), top-ups, and counts
 * of the cash against what should be there.
 */
class PettyCashController extends Controller
{
    /** The most a tin can be topped up by at once, in pence. */
    private const MAX_TOP_UP_CENTS = 100000;

    public function index(): View
    {
        $tins = PettyCashTin::with('holder')->orderBy('name')->get();

        return view('petty-cash.index', [
            'tins' => $tins,
            'balances' => $tins->mapWithKeys(fn (PettyCashTin $tin): array => [$tin->id => $tin->balanceCents()]),
            'counts' => $tins->mapWithKeys(fn (PettyCashTin $tin): array => [$tin->id => $tin->lastCount()]),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique(PettyCashTin::class)],
            'float' => ['required', 'decimal:0,2', 'min:0.01', 'max:'.(self::MAX_TOP_UP_CENTS / 100)],
            'holder_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
        ], ['name.unique' => 'There is already a tin with that name.', 'float.decimal' => 'Enter the float in pounds and pence, such as 150.00.']);

        $me = CurrentUser::get();
        $tin = DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $me): PettyCashTin {
            $tin = PettyCashTin::create(['name' => $data['name'], 'float_cents' => PurchaseOrder::parseCents($data['float']), 'holder_id' => $data['holder_id'] ?? null]);
            $tin->entries()->create(['kind' => 'top_up', 'amount_cents' => $tin->float_cents, 'description' => 'Opening float', 'entry_on' => today(), 'user_id' => $me->id]);

            return $tin;
        });

        return redirect()->route('petty-cash.show', $tin)->with('status', "{$tin->name} starts with ".PurchaseOrder::money($tin->float_cents).'.');
    }

    public function show(PettyCashTin $tin): View
    {
        $entries = $tin->entries()->with('user')->orderBy('entry_on')->orderBy('id')->get();
        $running = 0;
        $balances = $entries->mapWithKeys(function (PettyCashEntry $entry) use (&$running): array {
            $running += PettyCashTin::effectOf($entry);

            return [$entry->id => $running];
        });
        $receipts = StoredFile::where('attachable_type', 'petty_cash')->whereIn('attachable_id', $entries->pluck('id')->map(fn (int $id): string => (string) $id))
            ->orderBy('id')->get()->groupBy('attachable_id');

        return view('petty-cash.show', [
            'tin' => $tin->load('holder'),
            'entries' => $entries->reverse()->values(),
            'balances' => $balances,
            'balance' => $running,
            'receipts' => $receipts,
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Money out of the tin, with the receipt if there is one. Petty cash is for
     * small amounts, and a tin can't pay out more than it holds.
     */
    public function spend(Request $request, PettyCashTin $tin, FileStore $files): RedirectResponse
    {
        $data = $request->validateWithBag('spend', [
            'amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:'.(PettyCashEntry::MAX_SPEND_CENTS / 100)],
            'description' => ['required', 'string', 'max:160'],
            'entry_on' => ['required', 'date', 'before_or_equal:today'],
            'receipt' => ['nullable', 'file'],
        ], [
            'amount.max' => 'Petty cash is for up to '.PurchaseOrder::money(PettyCashEntry::MAX_SPEND_CENTS).'; claim larger amounts as an expense.',
            'amount.decimal' => 'Enter the amount in pounds and pence, such as 4.50.',
            'description.required' => 'Say what it was for.',
            'receipt.uploaded' => 'The receipt couldn’t be uploaded; it may be larger than the server allows.',
        ]);

        $receipt = $request->file('receipt');
        if ($receipt !== null) {
            $files->assertAcceptable($receipt);
        }

        $me = CurrentUser::get();
        $cents = PurchaseOrder::parseCents($data['amount']);
        $entry = DB::connection($tin->getConnectionName())->transaction(function () use ($tin, $data, $cents, $me, $receipt, $files): ?PettyCashEntry {
            $locked = PettyCashTin::whereKey($tin->id)->lockForUpdate()->firstOrFail();
            if ($cents > $locked->balanceCents()) {
                return null;
            }
            $entry = $locked->entries()->create(['kind' => 'spend', 'amount_cents' => $cents, 'description' => $data['description'], 'entry_on' => $data['entry_on'], 'user_id' => $me->id]);
            if ($receipt !== null) {
                $files->attach($me, 'petty_cash', (string) $entry->id, $receipt);
            }

            return $entry;
        });

        if ($entry === null) {
            return back()->withInput()->withErrors(['amount' => 'There isn’t that much in the tin. Top it up first.'], 'spend');
        }

        return redirect()->route('petty-cash.show', $tin)->with('status', 'Spent '.PurchaseOrder::money($cents)." on {$entry->description}.");
    }

    public function topUp(Request $request, PettyCashTin $tin): RedirectResponse
    {
        $data = $request->validateWithBag('topUp', [
            'amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:'.(self::MAX_TOP_UP_CENTS / 100)],
            'description' => ['nullable', 'string', 'max:160'],
        ], ['amount.decimal' => 'Enter the amount in pounds and pence, such as 50.00.']);

        $cents = PurchaseOrder::parseCents($data['amount']);
        $tin->entries()->create(['kind' => 'top_up', 'amount_cents' => $cents, 'description' => $data['description'] ?? null, 'entry_on' => today(), 'user_id' => CurrentUser::get()->id]);

        return redirect()->route('petty-cash.show', $tin)->with('status', 'Topped up by '.PurchaseOrder::money($cents).'.');
    }

    /**
     * A count of the cash in the tin. Any difference from the expected balance
     * is recorded, and the balance follows what was actually there.
     */
    public function count(Request $request, PettyCashTin $tin): RedirectResponse
    {
        $data = $request->validateWithBag('count', [
            'counted' => ['required', 'decimal:0,2', 'min:0', 'max:'.(self::MAX_TOP_UP_CENTS / 100 * 10)],
            'description' => ['nullable', 'string', 'max:160'],
        ], ['counted.decimal' => 'Enter what you counted in pounds and pence, such as 123.45.']);

        $counted = PurchaseOrder::parseCents($data['counted']);
        $difference = DB::connection($tin->getConnectionName())->transaction(function () use ($tin, $counted, $data): int {
            $locked = PettyCashTin::whereKey($tin->id)->lockForUpdate()->firstOrFail();
            $difference = $counted - $locked->balanceCents();
            $locked->entries()->create(['kind' => 'count', 'amount_cents' => $counted, 'difference_cents' => $difference, 'description' => $data['description'] ?? null, 'entry_on' => today(), 'user_id' => CurrentUser::get()->id]);

            return $difference;
        });

        $result = match (true) {
            $difference === 0 => 'It matches.',
            $difference < 0 => PurchaseOrder::money(-$difference).' short.',
            default => PurchaseOrder::money($difference).' over.',
        };

        return redirect()->route('petty-cash.show', $tin)->with('status', 'Counted '.PurchaseOrder::money($counted).". {$result}");
    }

    public function update(Request $request, PettyCashTin $tin): RedirectResponse
    {
        $data = $request->validate(['holder_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')]]);
        $tin->update(['holder_id' => $data['holder_id'] ?? null]);

        return back()->with('status', $tin->holder ? "{$tin->holder->name} now holds {$tin->name}." : "{$tin->name} has no holder.");
    }

    public function destroy(PettyCashTin $tin): RedirectResponse
    {
        $tin->delete();

        return redirect()->route('petty-cash.index')->with('status', "Removed {$tin->name}.");
    }
}
