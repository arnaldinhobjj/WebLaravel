<?php

namespace App\Http\Middleware;

use App\Support\Pdf;
use App\Support\Xlsx;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every CSV download can also come as Excel or PDF: add ?format=xlsx or
 * ?format=pdf to its link. The export is made as usual, then converted, so
 * each one gives the same columns in all three.
 */
class ConvertCsvExport
{
    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel', 'pdf' => 'PDF'];

    public function handle(Request $request, Closure $next): Response
    {
        $format = $request->query('format');
        $response = $next($request);
        if (! in_array($format, ['xlsx', 'pdf'], true) || ! $response->isOk() || ! str_starts_with((string) $response->headers->get('Content-Type'), 'text/csv')) {
            return $response;
        }

        $csv = $this->content($response);
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);
        $headings = fgetcsv($handle, escape: '') ?: [];
        $rows = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $rows[] = $row === [null] ? [] : $row;
        }
        fclose($handle);

        $name = preg_match('/filename="?([^";]+)\.csv"?/i', (string) $response->headers->get('Content-Disposition'), $match) === 1 ? $match[1] : 'export';
        $title = str($name)->replaceMatches('/-\d{4}-\d{2}-\d{2}$/', '')->replace(['-', '_'], ' ')->ucfirst()->toString();
        $headings = array_map('strval', $headings);
        [$content, $type] = $format === 'xlsx'
            ? [Xlsx::make($title, $headings, $rows), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            : [(new Pdf($title, landscape: true))->title($title, 'Exported '.now()->format('j M Y H:i').'.')->table($headings, $rows)->render(), 'application/pdf'];

        return response($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => 'attachment; filename="'.$name.'.'.$format.'"',
        ]);
    }

    private function content(Response $response): string
    {
        if (! $response instanceof StreamedResponse) {
            return (string) $response->getContent();
        }
        ob_start();
        $response->sendContent();

        return (string) ob_get_clean();
    }
}
