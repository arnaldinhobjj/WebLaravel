<?php

namespace App\Http\Controllers;

use App\Services\ExpiringSoon;
use App\Support\Csv;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The expiring soon report: certificates, contracts, insurance, licences,
 * training and the like that run out within the chosen window, from every
 * register the person may see.
 */
class ExpiringSoonReportController extends Controller
{
    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        [$days, $source] = $this->filters($request);
        $items = (new ExpiringSoon($me))->items($days, $source);

        return view('reports.expiring', [
            'days' => $days,
            'source' => $source,
            'sources' => array_intersect_key(ExpiringSoon::SOURCES, array_flip(ExpiringSoon::sourcesFor($me))),
            'items' => $items,
            'expired' => $items->filter(fn (array $item): bool => $item['date']->lt(today()))->count(),
            'thisMonth' => $items->filter(fn (array $item): bool => $item['date']->gte(today()) && $item['date']->lte(today()->addDays(30)))->count(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$days, $source] = $this->filters($request);
        $items = (new ExpiringSoon(CurrentUser::get()))->items($days, $source);

        return response()->streamDownload(function () use ($items) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Runs out', 'Days left', 'Register', 'What', 'Detail', 'Link'], escape: '');
            foreach ($items as $item) {
                fputcsv($out, [
                    $item['date']->toDateString(),
                    (int) today()->diffInDays($item['date'], false),
                    ...array_map(Csv::safe(...), [ExpiringSoon::SOURCES[$item['source']]['label'], $item['name'], $item['detail'], $item['url']]),
                ], escape: '');
            }
            fclose($out);
        }, 'expiring-soon-'.$days.'-days.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * The chosen window in days and register, if one was picked.
     *
     * @return array{0: int, 1: string|null}
     */
    private function filters(Request $request): array
    {
        $days = (int) $request->query('days', (string) ExpiringSoon::DEFAULT_WINDOW);
        $source = $request->query('source');

        return [
            in_array($days, ExpiringSoon::WINDOWS, true) ? $days : ExpiringSoon::DEFAULT_WINDOW,
            is_string($source) && in_array($source, ExpiringSoon::sourcesFor(CurrentUser::get()), true) ? $source : null,
        ];
    }
}
