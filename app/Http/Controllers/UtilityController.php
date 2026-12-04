<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Support\Csv;
use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Utilities: electricity, gas and water meters per building, their readings,
 * the use between readings, and readings that are overdue or unusually high.
 */
class UtilityController extends Controller
{
    /** Periods shown in a meter's chart. */
    public const CHART_PERIODS = 12;

    public function index(Request $request): View
    {
        $filters = $this->filters($request);
        $meters = $this->filtered($filters)->with(['building', 'latestReading', 'readings'])->orderBy('name')->get();
        $lastPeriods = $meters->mapWithKeys(fn (Meter $meter): array => [$meter->id => collect($meter->periods())->last()]);

        return view('utilities.index', [
            'meters' => $meters,
            'lastPeriods' => $lastPeriods,
            'overdue' => $meters->filter(fn (Meter $meter): bool => $meter->isReadingOverdue())->count(),
            'unusual' => $lastPeriods->filter(fn (?array $period): bool => $period['unusual'] ?? false)->count(),
            'filters' => $filters,
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function show(Meter $meter): View
    {
        $meter->load(['building', 'readings.user', 'latestReading']);
        $periods = $meter->periods();

        return view('utilities.show', [
            'meter' => $meter,
            'chart' => array_slice($periods, -self::CHART_PERIODS),
            'periodsByEnd' => collect($periods)->keyBy(fn (array $period): string => $period['to']->toDateString()),
        ]);
    }

    public function create(): View
    {
        return view('utilities.form', ['meter' => new Meter(['utility' => 'electricity', 'unit' => 'kWh', 'read_every_days' => 30]), 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $meter = Meter::create($request->validate($this->meterRules()));

        return redirect()->route('utilities.show', $meter)->with('status', "Added the meter {$meter->name}.");
    }

    public function edit(Meter $meter): View
    {
        return view('utilities.form', ['meter' => $meter, 'buildings' => Building::orderBy('name')->get(['id', 'name', 'code'])]);
    }

    public function update(Request $request, Meter $meter): RedirectResponse
    {
        $meter->update($request->validate($this->meterRules()));

        return redirect()->route('utilities.show', $meter)->with('status', 'Saved.');
    }

    public function destroy(Meter $meter): RedirectResponse
    {
        $meter->delete();

        return redirect()->route('utilities.index')->with('status', "Removed the meter {$meter->name} and its readings.");
    }

    /**
     * Records a reading. It can't be lower than the reading before it, or
     * higher than one after it: meters only count up.
     */
    public function storeReading(Request $request, Meter $meter): RedirectResponse
    {
        $data = $request->validate([
            'read_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'value' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $readOn = Carbon::createFromFormat('!Y-m-d', $data['read_on']);
        if ($meter->readings()->whereDate('read_on', $readOn)->exists()) {
            throw ValidationException::withMessages(['read_on' => 'There is already a reading for that day.']);
        }
        $value = round((float) $data['value'], 2);
        $before = $meter->readings()->where('read_on', '<', $readOn)->reorder()->orderByDesc('read_on')->first();
        $after = $meter->readings()->where('read_on', '>', $readOn)->first();

        if ($before !== null && $value < $before->value) {
            throw ValidationException::withMessages(['value' => "Lower than the reading on {$before->read_on->format('j M Y')} (".Meter::formatNumber($before->value).'). If the meter was replaced, add it as a new meter.']);
        }
        if ($after !== null && $value > $after->value) {
            throw ValidationException::withMessages(['value' => "Higher than the later reading on {$after->read_on->format('j M Y')} (".Meter::formatNumber($after->value).').']);
        }

        $meter->readings()->create(['read_on' => $readOn, 'value' => $value, 'note' => $data['note'] ?? null, 'user_id' => CurrentUser::get()->id]);

        $used = $before === null ? null : round($value - $before->value, 2);

        return redirect()->route('utilities.show', $meter)->with('status', 'Reading saved.'.($used === null ? '' : ' '.Meter::formatNumber($used)." {$meter->unit} used since {$before->read_on->format('j M')}."));
    }

    public function destroyReading(Meter $meter, MeterReading $reading): RedirectResponse
    {
        abort_unless($reading->meter_id === $meter->id, 404);
        $reading->delete();

        return redirect()->route('utilities.show', $meter)->with('status', 'Reading removed.');
    }

    /**
     * Every reading of the listed meters, with the use since the reading before.
     */
    public function export(Request $request): StreamedResponse
    {
        $meters = $this->filtered($this->filters($request))->with(['building', 'readings'])->orderBy('name')->get();

        return response()->streamDownload(function () use ($meters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Meter', 'Utility', 'Building', 'Read on', 'Reading', 'Unit', 'Used since last', 'Days', 'Per day'], escape: '');
            foreach ($meters as $meter) {
                $periods = collect($meter->periods())->keyBy(fn (array $period): string => $period['to']->toDateString());
                foreach ($meter->readings as $reading) {
                    $period = $periods->get($reading->read_on->toDateString());
                    fputcsv($out, array_map(Csv::safe(...), [
                        $meter->name, $meter->utilityLabel(), $meter->building?->name, $reading->read_on->toDateString(), $reading->value, $meter->unit,
                        $period['used'] ?? '', $period['days'] ?? '', $period['per_day'] ?? '',
                    ]), escape: '');
                }
            }
            fclose($out);
        }, 'meter-readings-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{utility: string, building: string}
     */
    private function filters(Request $request): array
    {
        return [
            'utility' => array_key_exists($utility = (string) $request->string('utility'), Meter::UTILITIES) ? $utility : '',
            'building' => ctype_digit($building = (string) $request->string('building')) ? $building : '',
        ];
    }

    /**
     * @param  array{utility: string, building: string}  $filters
     * @return Builder<Meter>
     */
    private function filtered(array $filters): Builder
    {
        return Meter::query()
            ->when($filters['utility'] !== '', fn (Builder $query) => $query->where('utility', $filters['utility']))
            ->when($filters['building'] !== '', fn (Builder $query) => $query->where('building_id', (int) $filters['building']));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function meterRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'utility' => ['required', Rule::in(array_keys(Meter::UTILITIES))],
            'unit' => ['required', 'string', 'max:20'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'serial' => ['nullable', 'string', 'max:60'],
            'read_every_days' => ['required', 'integer', 'min:1', 'max:366'],
        ];
    }
}
