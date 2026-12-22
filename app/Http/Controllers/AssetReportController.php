<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\CustomFieldColumns;
use App\Support\CustomFields;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the equipment Fort Vale still uses cost and is worth now, by category
 * and by building. Book value is written off in a straight line over each
 * category's useful life (or the item's own) down to its residual value,
 * and the depreciation schedule shows a calendar year's movements.
 */
class AssetReportController extends Controller
{
    public function index(Request $request): View
    {
        $equipment = $this->equipment();
        $years = $this->years();
        $year = in_array((int) $request->query('year'), $years, true) ? (int) $request->query('year') : $years[0];

        return view('reports.assets', [
            'totals' => $this->summarize($equipment),
            'byCategory' => $equipment->groupBy('category')
                ->map(fn (Collection $items, string $category): array => ['label' => Equipment::CATEGORIES[$category] ?? ucfirst($category), 'life' => Equipment::USEFUL_LIFE_YEARS[$category] ?? null, ...$this->summarize($items)])
                ->sortByDesc('book_cents')->values(),
            'byBuilding' => $equipment->groupBy(fn (Equipment $item): string => (string) $item->building_id)
                ->map(fn (Collection $items): array => ['label' => $items->first()->building?->label() ?? 'Not in a building', 'building' => $items->first()->building, ...$this->summarize($items)])
                ->sortByDesc('book_cents')->values(),
            'writtenOff' => $equipment->filter(fn (Equipment $item): bool => $item->isFullyDepreciated())->sortBy('purchased_on')->values(),
            'retired' => Equipment::where('status', 'retired')->count(),
            'year' => $year,
            'years' => $years,
            ...$this->schedule($year),
        ]);
    }

    /**
     * The report's items, then their custom fields for those who may see equipment.
     */
    public function export(): StreamedResponse
    {
        $equipment = $this->equipment()->sortBy('asset_tag');
        $custom = CurrentUser::get()->can('equipment.view')
            ? CustomFields::exportColumns('equipment', $equipment)
            : new CustomFieldColumns(new EloquentCollection, []);

        return response()->streamDownload(function () use ($equipment, $custom) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Asset tag', 'Name', 'Category', 'Status', 'Building', 'Bought', 'Cost', 'Useful life (years)', 'Book value', 'Warranty ends', 'Residual value', ...$custom->headings()], escape: '');
            foreach ($equipment as $item) {
                $book = $item->bookValueCents();
                fputcsv($out, array_map(Csv::safe(...), [
                    $item->asset_tag, $item->name, $item->categoryLabel(), $item->statusLabel(), $item->building?->label(),
                    $item->purchased_on?->toDateString(),
                    $item->purchase_cost_cents === null ? null : number_format($item->purchase_cost_cents / 100, 2, '.', ''),
                    $item->usefulLifeYears(),
                    $book === null ? null : number_format($book / 100, 2, '.', ''),
                    $item->warranty_ends_on?->toDateString(),
                    $item->residual_cents === null ? null : number_format($item->residual_cents / 100, 2, '.', ''),
                    ...$custom->valuesFor($item),
                ]), escape: '');
            }
            fclose($out);
        }, 'assets-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Years with equipment on the books, newest first, back to the earliest
     * purchase.
     *
     * @return list<int>
     */
    private function years(): array
    {
        $first = Equipment::whereNotNull('purchase_cost_cents')->min('purchased_on');
        $now = (int) today()->format('Y');

        return range($now, $first === null ? $now : min($now, (int) Carbon::parse($first)->format('Y')));
    }

    /**
     * A year's depreciation by category: what was on the books on the last
     * day of the year before, what was bought, written off and disposed of
     * in the year, and what is left at the end of it (or today, for this
     * year). Retired equipment without a disposal date is left out, as its
     * value can't be placed.
     *
     * @return array{schedule: Collection<int, array{label: string, opening: int, additions: int, charge: int, disposals: int, closing: int}>, scheduleTotals: array{opening: int, additions: int, charge: int, disposals: int, closing: int}, closesOn: Carbon, disposed: Collection<int, Equipment>, undated: int}
     */
    private function schedule(int $year): array
    {
        $opensOn = Carbon::create($year - 1, 12, 31);
        $startsOn = Carbon::create($year);
        $closesOn = Carbon::create($year, 12, 31)->min(today());

        $priced = Equipment::whereNotNull('purchase_cost_cents')->whereNotNull('purchased_on')->get();
        $undated = $priced->filter(fn (Equipment $item): bool => $item->status === 'retired' && $item->disposed_on === null);
        $onBooks = $priced->diff($undated)->filter(fn (Equipment $item): bool => $item->purchased_on->lte($closesOn) && ($item->disposed_on === null || $item->disposed_on->gte($startsOn)));

        $rows = $onBooks->groupBy('category')->map(function (Collection $items, string $category) use ($opensOn, $closesOn): array {
            $row = ['label' => Equipment::CATEGORIES[$category] ?? ucfirst($category), 'opening' => 0, 'additions' => 0, 'charge' => 0, 'disposals' => 0, 'closing' => 0];
            foreach ($items as $item) {
                $opening = $item->purchased_on->lte($opensOn) ? $item->bookValueCents($opensOn) : 0;
                $addition = $item->purchased_on->gt($opensOn) ? $item->purchase_cost_cents : 0;
                $leftOn = $item->disposed_on !== null && $item->disposed_on->lte($closesOn) ? $item->disposed_on : null;
                $disposal = $leftOn === null ? 0 : $item->bookValueCents($leftOn);
                $closing = $leftOn === null ? $item->bookValueCents($closesOn) : 0;

                $row['opening'] += $opening;
                $row['additions'] += $addition;
                $row['charge'] += $opening + $addition - $disposal - $closing;
                $row['disposals'] += $disposal;
                $row['closing'] += $closing;
            }

            return $row;
        })->sortBy('label')->values();

        $totals = [];
        foreach (['opening', 'additions', 'charge', 'disposals', 'closing'] as $column) {
            $totals[$column] = (int) $rows->sum($column);
        }

        return [
            'schedule' => $rows,
            'scheduleTotals' => $totals,
            'closesOn' => $closesOn,
            'disposed' => $onBooks->filter(fn (Equipment $item): bool => $item->disposed_on !== null && $item->disposed_on->lte($closesOn))->sortBy('disposed_on')->values(),
            'undated' => $undated->count(),
        ];
    }

    /**
     * Everything not retired.
     *
     * @return Collection<int, Equipment>
     */
    private function equipment(): Collection
    {
        return Equipment::with('building')->where('status', '!=', 'retired')->get();
    }

    /**
     * @param  Collection<int, Equipment>  $items
     * @return array{count: int, cost_cents: int, book_cents: int, unpriced: int}
     */
    private function summarize(Collection $items): array
    {
        $priced = $items->filter(fn (Equipment $item): bool => $item->bookValueCents() !== null);

        return [
            'count' => $items->count(),
            'cost_cents' => (int) $priced->sum('purchase_cost_cents'),
            'book_cents' => (int) $priced->sum(fn (Equipment $item): int => $item->bookValueCents()),
            'unpriced' => $items->count() - $priced->count(),
        ];
    }
}
