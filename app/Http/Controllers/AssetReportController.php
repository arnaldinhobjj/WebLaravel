<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use App\Support\Csv;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the equipment Fort Vale still uses cost and is worth now, by category
 * and by building. Book value is written off in a straight line over each
 * category's useful life.
 */
class AssetReportController extends Controller
{
    public function index(): View
    {
        $equipment = $this->equipment();

        return view('reports.assets', [
            'totals' => $this->summarize($equipment),
            'byCategory' => $equipment->groupBy('category')
                ->map(fn (Collection $items, string $category): array => ['label' => Equipment::CATEGORIES[$category] ?? ucfirst($category), 'life' => Equipment::USEFUL_LIFE_YEARS[$category] ?? null, ...$this->summarize($items)])
                ->sortByDesc('book_cents')->values(),
            'byBuilding' => $equipment->groupBy(fn (Equipment $item): string => (string) $item->building_id)
                ->map(fn (Collection $items): array => ['label' => $items->first()->building?->label() ?? 'Not in a building', 'building' => $items->first()->building, ...$this->summarize($items)])
                ->sortByDesc('book_cents')->values(),
            'writtenOff' => $equipment->filter(fn (Equipment $item): bool => $item->bookValueCents() === 0)->sortBy('purchased_on')->values(),
            'retired' => Equipment::where('status', 'retired')->count(),
        ]);
    }

    public function export(): StreamedResponse
    {
        $equipment = $this->equipment()->sortBy('asset_tag');

        return response()->streamDownload(function () use ($equipment) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Asset tag', 'Name', 'Category', 'Status', 'Building', 'Bought', 'Cost', 'Useful life (years)', 'Book value', 'Warranty ends'], escape: '');
            foreach ($equipment as $item) {
                $book = $item->bookValueCents();
                fputcsv($out, array_map(Csv::safe(...), [
                    $item->asset_tag, $item->name, $item->categoryLabel(), $item->statusLabel(), $item->building?->label(),
                    $item->purchased_on?->toDateString(),
                    $item->purchase_cost_cents === null ? null : number_format($item->purchase_cost_cents / 100, 2, '.', ''),
                    $item->usefulLifeYears(),
                    $book === null ? null : number_format($book / 100, 2, '.', ''),
                    $item->warranty_ends_on?->toDateString(),
                ]), escape: '');
            }
            fclose($out);
        }, 'assets-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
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
