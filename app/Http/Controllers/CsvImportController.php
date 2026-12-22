<?php

namespace App\Http\Controllers;

use App\Services\CsvImports;
use App\Support\CurrentUser;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Importing people, equipment and training records from a CSV file: all
 * rows or none, with a check first.
 */
class CsvImportController extends Controller
{
    public function show(string $kind): View
    {
        return view('imports.show', ['kind' => $kind, 'import' => $this->kind($kind), 'mayUpdate' => CsvImports::mayUpdate(CurrentUser::get(), $kind)]);
    }

    /**
     * A file with the header line and one example row to fill in.
     */
    public function template(string $kind): StreamedResponse
    {
        $columns = $this->kind($kind)['columns'];

        return response()->streamDownload(function () use ($columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_keys($columns), escape: '');
            fputcsv($out, array_column($columns, 'example'), escape: '');
            fclose($out);
        }, "{$kind}-import.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, string $kind, CsvImports $imports): RedirectResponse
    {
        $import = $this->kind($kind);
        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel'],
            'check_only' => ['boolean'],
            'invite' => ['boolean'],
            'update_existing' => ['boolean'],
        ], ['file.mimetypes' => 'Save the spreadsheet as CSV and upload that.']);
        $me = CurrentUser::get();
        $updateExisting = $request->boolean('update_existing');
        abort_if($updateExisting && ! CsvImports::mayUpdate($me, $kind), 403);

        $read = CsvImports::read($request->file('file')->getRealPath(), $kind);
        if ($read['problems'] !== []) {
            return back()->withInput($request->except('file'))->withErrors(['file' => $read['problems'][0]]);
        }
        $checked = $imports->check($kind, $read['rows'], $updateExisting);
        if ($checked['problems'] !== []) {
            $count = count($checked['problems']);

            return back()->withInput($request->except('file'))->with('import_problems', $checked['problems'])
                ->withErrors(['file' => 'Nothing was added: '.($count === 1 ? '1 row needs fixing. Fix it' : "{$count} rows need fixing. Fix them").' and upload the file again.']);
        }
        $count = count($checked['ready']);
        $toUpdate = count(array_filter($checked['ready'], fn (array $values): bool => isset($values['existing'])));
        if ($request->boolean('check_only')) {
            return back()->withInput($request->except('file'))->with('status', "All {$count} ".str('row')->plural($count).' are fine'
                .($toUpdate > 0 ? ': '.($count - $toUpdate)." to add and {$toUpdate} to update" : '')
                .'. Untick “Only check” to '.($toUpdate > 0 ? 'save them.' : 'add them.'));
        }

        $saved = $imports->save($kind, $checked['ready'], $me);
        $invited = 0;
        if ($kind === 'people' && $request->boolean('invite')) {
            foreach ($saved['created'] as $person) {
                $invited += app(Invitations::class)->send($person, $me) ? 1 : 0;
            }
        }

        $noun = match ($kind) {
            'people' => 'person',
            'equipment' => 'piece of equipment',
            default => 'training record',
        };
        $plural = match ($kind) {
            'people' => 'people',
            'equipment' => 'pieces of equipment',
            default => 'training records',
        };
        $added = count($saved['created']);
        $updated = count($saved['updated']);
        $what = fn (int $number): string => $number.' '.($number === 1 ? $noun : $plural);
        $summary = match (true) {
            $updated === 0 => 'Added '.$what($added),
            $added === 0 => 'Updated '.$what($updated),
            default => 'Added '.$what($added)." and updated {$updated}",
        };

        return redirect()->route($import['back'])->with('status', "{$summary} from the file."
            .($invited > 0 ? " Emailed {$invited} ".str('invite')->plural($invited).'.' : ''));
    }

    /**
     * @return array{label: string, permission: string, back: string, columns: array<string, array{required: bool, help: string, example: string}>}
     */
    private function kind(string $kind): array
    {
        $import = CsvImports::for(CurrentUser::get())[$kind] ?? null;
        abort_if(! isset(CsvImports::KINDS[$kind]), 404);
        abort_if($import === null, 403);

        return $import;
    }
}
