<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\WasteCollection;
use App\Support\Csv;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The waste log: collections by stream, monthly totals and the recycling rate.
 */
class WasteController extends Controller
{
    public function index(Request $request): View
    {
        $year = $this->year($request);
        $collections = $this->collectionsIn($year);

        return view('waste.index', [
            'year' => $year,
            'months' => WasteCollection::monthlyTotals($collections),
            'yearTotals' => WasteCollection::totals($collections),
            'lastYearRate' => WasteCollection::totals($this->collectionsIn($year - 1))['rate'],
            'usedStreams' => collect(WasteCollection::STREAMS)->filter(fn (string $label, string $stream): bool => $collections->contains('stream', $stream))->all(),
            'recent' => WasteCollection::with(['building', 'user'])->where('collected_on', '>=', "{$year}-01-01")->where('collected_on', '<', ($year + 1).'-01-01')->latest('collected_on')->latest('id')->limit(25)->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'contractors' => WasteCollection::whereNotNull('contractor')->distinct()->orderBy('contractor')->pluck('contractor'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'collected_on' => ['required', 'date', 'before_or_equal:today'],
            'stream' => ['required', Rule::in(array_keys(WasteCollection::STREAMS))],
            'weight_kg' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'contractor' => ['nullable', 'string', 'max:80'],
            'transfer_note' => ['nullable', 'string', 'max:40'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'note' => ['nullable', 'string', 'max:200'],
        ], ['collected_on.before_or_equal' => 'Log a collection once it has happened.', 'weight_kg.gt' => 'Enter the weight in kilograms.']);

        $collection = WasteCollection::create($data + ['user_id' => CurrentUser::get()->id]);

        return redirect()->route('waste.index', ['year' => $collection->collected_on->year])
            ->with('status', 'Logged '.number_format($collection->weight_kg, 1)." kg of {$collection->streamLabel()} on {$collection->collected_on->format('j M Y')}.");
    }

    public function destroy(WasteCollection $collection): RedirectResponse
    {
        $collection->delete();

        return back()->with('status', 'Collection removed.');
    }

    public function export(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $collections = $this->collectionsIn($year)->load(['building', 'user']);

        return response()->streamDownload(function () use ($collections) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Stream', 'Recycled', 'Weight (kg)', 'Contractor', 'Transfer note', 'Building', 'Note', 'Logged by'], escape: '');
            foreach ($collections as $collection) {
                fputcsv($out, array_map(Csv::safe(...), [
                    $collection->collected_on->toDateString(), $collection->streamLabel(), WasteCollection::isRecycled($collection->stream) ? 'Yes' : 'No',
                    number_format($collection->weight_kg, 1, '.', ''), $collection->contractor, $collection->transfer_note,
                    $collection->building?->name, $collection->note, $collection->user?->name,
                ]), escape: '');
            }
            fclose($out);
        }, "waste-{$year}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<int, WasteCollection>
     */
    private function collectionsIn(int $year): Collection
    {
        return WasteCollection::where('collected_on', '>=', "{$year}-01-01")->where('collected_on', '<', ($year + 1).'-01-01')->orderBy('collected_on')->orderBy('id')->get();
    }

    /**
     * The year asked for, within a few years of now; this year otherwise.
     */
    private function year(Request $request): int
    {
        $year = (int) $request->query('year', (string) now()->year);

        return $year >= now()->year - 10 && $year <= now()->year ? $year : now()->year;
    }
}
