<?php

namespace App\Http\Controllers;

use App\Models\PackagingMovement;
use App\Models\PackagingType;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Returnable packaging: pallets, roll cages and crates that come in with
 * deliveries and go back out, and the balance held with each supplier or
 * haulier.
 */
class PackagingController extends Controller
{
    /** Movements listed under the balances. */
    private const RECENT = 30;

    public function index(): View
    {
        $balances = PackagingMovement::balances();

        return view('packaging.index', [
            'balances' => $balances,
            'weHold' => (int) $balances->where('balance', '>', 0)->sum('balance'),
            'theyHold' => (int) -$balances->where('balance', '<', 0)->sum('balance'),
            'theirDepositCents' => (int) $balances->where('balance', '<', 0)->sum('deposit_cents'),
            'idle' => $balances->where('idle', true)->count(),
            'movements' => PackagingMovement::with(['type', 'recordedBy'])->orderByDesc('moved_on')->orderByDesc('id')->limit(self::RECENT)->get(),
            'types' => PackagingType::orderByDesc('is_active')->orderBy('name')->get(),
            'counterparties' => PackagingMovement::query()->distinct()->orderBy('counterparty')->pluck('counterparty')
                ->merge(Supplier::orderBy('name')->pluck('name'))->unique(fn (string $name): string => mb_strtolower($name))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('movement', [
            'packaging_type_id' => ['required', 'integer', Rule::exists(PackagingType::class, 'id')->where('is_active', true)],
            'counterparty' => ['required', 'string', 'max:120'],
            'direction' => ['required', Rule::in(array_keys(PackagingMovement::DIRECTIONS))],
            'quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], [
            'packaging_type_id.exists' => 'Pick a kind of packaging that’s still in use.',
            'counterparty.required' => 'Say who it came from or went to.',
            'moved_on.before_or_equal' => 'It can’t move in the future.',
        ]);

        $counterparty = trim(preg_replace('/\s+/', ' ', $data['counterparty']));
        // Keep the spelling already in use, so balances add up.
        $counterparty = PackagingMovement::query()->whereRaw('lower(counterparty) = ?', [mb_strtolower($counterparty)])->value('counterparty') ?? $counterparty;

        $movement = PackagingMovement::create([
            ...$data,
            'counterparty' => $counterparty,
            'reference' => filled($data['reference'] ?? null) ? trim($data['reference']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
            'recorded_by_id' => CurrentUser::get()->id,
        ]);

        return redirect()->route('packaging.index')->with('status', ($movement->direction === 'in' ? 'Received' : 'Sent back')." {$movement->quantity} × {$movement->type->name}, ".($movement->direction === 'in' ? 'from' : 'to')." {$counterparty}.");
    }

    public function storeType(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('type', [
            'name' => ['required', 'string', 'max:80', Rule::unique(PackagingType::class, 'name')],
            'deposit' => ['nullable', 'regex:/^\d{1,4}(\.\d{1,2})?$/'],
        ], [
            'name.unique' => 'There’s already a kind of packaging with that name.',
            'deposit.regex' => 'Give the deposit in pounds, e.g. 12 or 12.50.',
        ]);

        PackagingType::create(['name' => trim($data['name']), 'deposit_cents' => filled($data['deposit'] ?? null) ? PurchaseOrder::parseCents($data['deposit']) : null]);

        return redirect()->route('packaging.index')->with('status', 'Added '.trim($data['name']).'.');
    }

    public function toggleType(PackagingType $packagingType): RedirectResponse
    {
        $packagingType->update(['is_active' => ! $packagingType->is_active]);

        return redirect()->route('packaging.index')->with('status', $packagingType->is_active ? "{$packagingType->name} is back in use." : "{$packagingType->name} is no longer offered.");
    }
}
