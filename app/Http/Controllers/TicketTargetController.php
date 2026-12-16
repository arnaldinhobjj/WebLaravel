<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\User;
use App\Support\TicketAssignment;
use App\Support\TicketTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Response targets per priority (how soon tickets should get a first reply
 * and be resolved) and assignment rules per category. Anyone who sees
 * tickets can read them; changing them needs "Set response targets and
 * assignment rules".
 */
class TicketTargetController extends Controller
{
    public function edit(): View
    {
        return view('tickets.targets', [
            'targets' => TicketTargets::all(),
            'priorities' => array_reverse(TicketPriority::cases()),
            'canEdit' => Gate::allows('tickets.targets'),
            'rules' => TicketAssignment::rules(),
            'agents' => User::whoCan('tickets.edit')->sortBy('name')->values(),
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

    public function updateAssignment(Request $request): RedirectResponse
    {
        $agentIds = User::whoCan('tickets.edit')->modelKeys();
        $data = $request->validateWithBag('assignment', [
            'rules' => ['array'],
            'rules.*.mode' => ['required', Rule::in(array_keys(TicketAssignment::MODES))],
            'rules.*.people' => ['array'],
            'rules.*.people.*' => ['integer', Rule::in($agentIds)],
        ]);

        $rules = [];
        foreach (array_keys(Ticket::CATEGORIES) as $category) {
            $mode = $data['rules'][$category]['mode'] ?? 'off';
            $people = array_values(array_unique(array_map('intval', $data['rules'][$category]['people'] ?? [])));
            $rules[$category] = ['mode' => $people === [] ? 'off' : $mode, 'people' => $people];
        }
        TicketAssignment::save($rules);

        return redirect()->route('tickets.targets.edit')->with('status', 'Assignment rules saved.');
    }
}
