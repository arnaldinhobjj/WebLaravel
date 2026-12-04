<?php

namespace App\Http\Controllers;

use App\Models\SavedTicketView;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Saved ticket lists: a name for the filters, tab and sort now showing, so
 * they open again with one click above the ticket list. Each person's own.
 */
class SavedTicketViewController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['nullable', 'string', 'max:200'],
        ]);
        $me = CurrentUser::get();

        if ($me->savedTicketViews()->count() >= SavedTicketView::MAX_PER_PERSON) {
            throw ValidationException::withMessages(['name' => 'You can save up to '.SavedTicketView::MAX_PER_PERSON.' views. Delete one first.']);
        }

        $filters = array_filter(
            array_intersect_key($data['filters'] ?? [], array_flip(TicketController::FILTERS)),
            fn (?string $value): bool => $value !== null && $value !== '',
        );
        $view = $me->savedTicketViews()->create(['name' => trim($data['name']), 'filters' => $filters]);

        return redirect()->to($view->url())->with('status', "Saved “{$view->name}”.");
    }

    public function destroy(SavedTicketView $view): RedirectResponse
    {
        // Someone else's view answers 404, so ids don't reveal anything.
        abort_unless($view->user_id === CurrentUser::get()->id, 404);
        $view->delete();

        return back()->with('status', "Deleted “{$view->name}”.");
    }
}
