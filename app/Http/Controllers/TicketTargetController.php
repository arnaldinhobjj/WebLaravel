<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Support\TicketTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Response targets per priority: how soon tickets should get a first reply
 * and be resolved. Anyone who sees tickets can read them; changing them
 * needs "Set response targets".
 */
class TicketTargetController extends Controller
{
    public function edit(): View
    {
        return view('tickets.targets', [
            'targets' => TicketTargets::all(),
            'priorities' => array_reverse(TicketPriority::cases()),
            'canEdit' => Gate::allows('tickets.targets'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (TicketPriority::cases() as $priority) {
            $rules["targets.{$priority->value}.respond"] = ['nullable', 'integer', 'min:1', 'max:2000'];
            $rules["targets.{$priority->value}.resolve"] = ['nullable', 'integer', 'min:1', 'max:2000', "gte:targets.{$priority->value}.respond"];
        }
        $data = $request->validate($rules, ['*.gte' => 'Resolving can’t be due before the first reply.']);

        $targets = [];
        foreach (TicketPriority::cases() as $priority) {
            $targets[$priority->value] = [
                'respond' => isset($data['targets'][$priority->value]['respond']) ? (int) $data['targets'][$priority->value]['respond'] : null,
                'resolve' => isset($data['targets'][$priority->value]['resolve']) ? (int) $data['targets'][$priority->value]['resolve'] : null,
            ];
        }
        TicketTargets::save($targets);

        return redirect()->route('tickets.targets.edit')->with('status', 'Response targets saved. They apply to tickets opened from now on, and to tickets whose priority changes.');
    }
}
