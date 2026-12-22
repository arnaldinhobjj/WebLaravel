<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Models\AppSetting;
use App\Models\Ticket;
use App\Models\TicketRequestType;
use App\Models\User;
use App\Support\TicketAssignment;
use App\Support\TicketTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Response targets per priority (how soon tickets should get a first reply
 * and be resolved) and assignment rules per request form, subject word
 * and category. Anyone who sees tickets can read them; changing them needs
 * "Set response targets and assignment rules".
 */
class TicketTargetController extends Controller
{
    /** Empty subject-word rows shown under the saved ones. */
    public const BLANK_KEYWORD_ROWS = 3;

    public function edit(): View
    {
        return view('tickets.targets', [
            'targets' => TicketTargets::all(),
            'priorities' => array_reverse(TicketPriority::cases()),
            'canEdit' => Gate::allows('tickets.targets'),
            'rules' => TicketAssignment::rules(),
            'forms' => TicketRequestType::orderBy('name')->get(['id', 'name', 'is_active']),
            'formRules' => TicketAssignment::formRules(),
            'keywordRules' => TicketAssignment::keywordRules(),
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
        // The form's last field. Without it PHP cut the form short (max_input_vars)
        // or the page is an old one, and saving would switch off the missing rules.
        if (! $request->boolean('complete')) {
            throw ValidationException::withMessages(['complete' => 'Nothing was saved, because the form didn’t arrive in full. Reload the page and try again. If it keeps happening, choose fewer people per rule, or ask whoever runs the server to raise PHP’s max_input_vars.'])->errorBag('assignment');
        }

        $agentIds = User::whoCan('tickets.edit')->modelKeys();
        $data = $request->validateWithBag('assignment', [
            'rules' => ['array'],
            'rules.*.mode' => ['required', Rule::in(array_keys(TicketAssignment::MODES))],
            'rules.*.people' => ['array'],
            'rules.*.people.*' => ['integer', Rule::in($agentIds)],
            'forms' => ['array'],
            'forms.*.mode' => ['required', Rule::in(array_keys(TicketAssignment::MODES))],
            'forms.*.people' => ['array'],
            'forms.*.people.*' => ['integer', Rule::in($agentIds)],
            'keywords' => ['array', 'max:'.(TicketAssignment::MAX_KEYWORDS + self::BLANK_KEYWORD_ROWS)],
            'keywords.*.keyword' => ['nullable', 'string', 'max:'.TicketAssignment::KEYWORD_LENGTH],
            'keywords.*.mode' => ['required', Rule::in(array_keys(TicketAssignment::MODES))],
            'keywords.*.people' => ['array'],
            'keywords.*.people.*' => ['integer', Rule::in($agentIds)],
        ], ['keywords.*.keyword.max' => 'Keep words to '.TicketAssignment::KEYWORD_LENGTH.' characters.']);

        // Empty rows are dropped; the same word twice keeps only the first.
        $keywordRules = collect($data['keywords'] ?? [])
            ->map(fn (array $row): array => ['keyword' => trim((string) ($row['keyword'] ?? ''))] + $this->rule($row))
            ->filter(fn (array $rule): bool => $rule['keyword'] !== '')
            ->unique(fn (array $rule): string => mb_strtolower($rule['keyword']))
            ->values();
        if ($keywordRules->count() > TicketAssignment::MAX_KEYWORDS) {
            throw ValidationException::withMessages(['keywords' => 'Up to '.TicketAssignment::MAX_KEYWORDS.' subject words.'])->errorBag('assignment');
        }

        $rules = [];
        foreach (array_keys(Ticket::CATEGORIES) as $category) {
            $rules[$category] = $this->rule($data['rules'][$category] ?? []);
        }
        $formRules = [];
        foreach (TicketRequestType::pluck('id') as $formId) {
            $rule = $this->rule($data['forms'][$formId] ?? []);
            if ($rule['mode'] !== 'off') {
                $formRules[(int) $formId] = $rule;
            }
        }

        DB::connection((new AppSetting)->getConnectionName())->transaction(function () use ($rules, $formRules, $keywordRules): void {
            TicketAssignment::save($rules);
            TicketAssignment::saveFormRules($formRules);
            TicketAssignment::saveKeywordRules($keywordRules->all());
        });

        return redirect()->route('tickets.targets.edit')->with('status', 'Assignment rules saved.');
    }

    /**
     * A rule as saved: no people means it is off.
     *
     * @param  array{mode?: string, people?: list<int|string>}  $row
     * @return array{mode: string, people: list<int>}
     */
    private function rule(array $row): array
    {
        $people = array_values(array_unique(array_map('intval', $row['people'] ?? [])));

        return ['mode' => $people === [] ? 'off' : ($row['mode'] ?? 'off'), 'people' => $people];
    }
}
