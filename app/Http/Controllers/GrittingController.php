<?php

namespace App\Http\Controllers;

use App\Models\GrittingArea;
use App\Models\GrittingRun;
use App\Models\SaltDelivery;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The winter gritting log: when each round was done, where, with how much
 * salt, and the salt left in stock.
 */
class GrittingController extends Controller
{
    public function index(): View
    {
        $winterStart = GrittingRun::winterStart();
        $thisWinter = GrittingRun::where('done_at', '>=', $winterStart);

        return view('gritting.index', [
            'areas' => GrittingArea::orderBy('position')->orderBy('name')->get(),
            'runs' => GrittingRun::with('user')->latest('done_at')->latest('id')->paginate(20),
            'lastRun' => GrittingRun::latest('done_at')->latest('id')->first(),
            'stock' => GrittingRun::saltInStock(),
            'winterStart' => $winterStart,
            'winterRuns' => $thisWinter->clone()->count(),
            'winterSalt' => (int) $thisWinter->clone()->sum('salt_kg'),
            'deliveries' => SaltDelivery::latest('delivered_on')->latest('id')->limit(5)->get(),
        ]);
    }

    public function storeRun(Request $request): RedirectResponse
    {
        $active = GrittingArea::where('active', true)->orderBy('position')->orderBy('name')->get();
        $data = $request->validateWithBag('run', [
            'areas' => ['required', 'array', 'min:1'],
            'areas.*' => ['integer', Rule::in($active->modelKeys())],
            'salt_kg' => ['required', 'integer', 'min:0', 'max:5000'],
            'air_temp_c' => ['nullable', 'numeric', 'between:-30,20'],
            'done_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'areas.required' => 'Tick the areas you gritted.',
            'areas.*.in' => 'Tick the areas you gritted.',
        ]);
        $doneAt = isset($data['done_at']) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['done_at']) : CarbonImmutable::now();
        if ($doneAt->isFuture()) {
            return back()->withInput()->withErrors(['done_at' => 'The round can’t be in the future.'], 'run');
        }

        GrittingRun::create([
            'done_at' => $doneAt,
            // The names as they are now, so renaming an area later doesn't rewrite history.
            'areas' => $active->whereIn('id', array_map('intval', $data['areas']))->pluck('name')->values()->all(),
            'salt_kg' => (int) $data['salt_kg'],
            'air_temp_c' => $data['air_temp_c'] ?? null,
            'note' => $data['note'] ?? null,
            'user_id' => CurrentUser::get()->id,
        ]);

        $stock = GrittingRun::saltInStock();

        return redirect()->route('gritting.index')->with('status', 'Gritting logged. '.match (true) {
            $stock < 0 => 'That’s more salt than the log says was delivered: record the last delivery.',
            $stock < GrittingRun::LOW_SALT_KG => "Only {$stock} kg of salt left: order more.",
            default => "{$stock} kg of salt left.",
        });
    }

    public function storeDelivery(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('delivery', [
            'delivered_on' => ['required', 'date', 'before_or_equal:today'],
            'kg' => ['required', 'integer', 'min:1', 'max:100000'],
            'supplier' => ['nullable', 'string', 'max:120'],
        ], ['delivered_on.before_or_equal' => 'The delivery can’t be in the future.']);

        SaltDelivery::create($data + ['user_id' => CurrentUser::get()->id]);

        return redirect()->route('gritting.index')->with('status', "{$data['kg']} kg of salt added. ".GrittingRun::saltInStock().' kg in stock.');
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('area', ['name' => ['required', 'string', 'max:80']]);
        GrittingArea::create(['name' => $data['name'], 'position' => (int) GrittingArea::max('position') + 1]);

        return redirect()->route('gritting.index')->with('status', "Added {$data['name']}.");
    }

    /**
     * Stop listing an area on the form (it stays in past runs), or list it again.
     */
    public function toggleArea(GrittingArea $area): RedirectResponse
    {
        $area->update(['active' => ! $area->active]);

        return redirect()->route('gritting.index')->with('status', $area->active ? "{$area->name} is back on the list." : "{$area->name} taken off the list.");
    }
}
