<?php

namespace App\Http\Controllers;

use App\Models\DeletedRecord;
use App\Support\Like;
use App\Support\RecycleBin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The recycle bin: deleted records from every area, kept for 30 days.
 */
class RecycleBinController extends Controller
{
    public function index(Request $request): View
    {
        $type = (string) $request->string('type');
        $term = trim((string) $request->string('q'));

        $records = DeletedRecord::query()
            ->select(['id', 'model', 'record_key', 'label', 'is_complete', 'deleted_by_id', 'created_at'])
            ->with('deletedBy:id,name')
            ->when($type !== '', fn ($query) => $query->where('model', $type))
            ->when($term !== '', fn ($query) => $query->whereRaw('lower(label) like ? escape \'!\'', [Like::contains(mb_strtolower($term))]))
            ->latest('created_at')
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        $types = DeletedRecord::query()->distinct()->orderBy('model')->pluck('model')
            ->mapWithKeys(fn (string $model): array => [$model => (new DeletedRecord(['model' => $model]))->typeLabel()])
            ->sort();

        return view('recycle-bin.index', ['records' => $records, 'types' => $types, 'type' => $type, 'term' => $term]);
    }

    public function restore(DeletedRecord $record): RedirectResponse
    {
        $label = $record->label;
        $type = $record->typeLabel();
        $problem = RecycleBin::restore($record);

        return $problem === null
            ? back()->with('status', "{$type} “{$label}” is back.")
            : back()->withErrors(['restore' => $problem]);
    }

    public function destroy(DeletedRecord $record): RedirectResponse
    {
        $record->forget();

        return back()->with('status', 'Deleted for good.');
    }
}
