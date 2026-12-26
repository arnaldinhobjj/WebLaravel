<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Models\Ticket;
use App\Models\TicketRequestType;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who a new ticket goes to when nobody chose an assignee: always one person,
 * taking turns, or whoever has the fewest open tickets. Rules are set per
 * request form, per word in the subject and per category, tried in that
 * order; a rule that is off or finds nobody free passes to the next one.
 * Only active people who can edit tickets, aren't out of office and didn't open
 * the ticket themselves are picked.
 */
class TicketAssignment
{
    public const MODES = [
        'off' => 'Leave unassigned',
        'person' => 'Always the first person listed',
        'turns' => 'Take turns',
        'least_busy' => 'Whoever has the fewest open tickets',
    ];

    /** How many subject-word rules can be set. */
    public const MAX_KEYWORDS = 30;

    public const KEYWORD_LENGTH = 60;

    /**
     * @return array<string, array{mode: string, people: list<int>}>
     */
    public static function rules(): array
    {
        $saved = (array) AppSetting::get('tickets.assignment', []);

        return collect(Ticket::CATEGORIES)->map(fn (string $label, string $category): array => self::clean((array) ($saved[$category] ?? [])))->all();
    }

    /**
     * @param  array<string, array{mode: string, people: list<int>}>  $rules
     */
    public static function save(array $rules): void
    {
        AppSetting::put('tickets.assignment', $rules);
    }

    /**
     * Rules per request form, keyed by the form's id. Forms with no saved rule are left out.
     *
     * @return array<int, array{mode: string, people: list<int>}>
     */
    public static function formRules(): array
    {
        $rules = [];
        foreach ((array) AppSetting::get('tickets.assignment.forms', []) as $formId => $rule) {
            $rules[(int) $formId] = self::clean((array) $rule);
        }

        return $rules;
    }

    /**
     * @param  array<int, array{mode: string, people: list<int>}>  $rules
     */
    public static function saveFormRules(array $rules): void
    {
        AppSetting::put('tickets.assignment.forms', (object) array_filter($rules, fn (array $rule): bool => $rule['mode'] !== 'off'));
    }

    /**
     * Rules by a word or phrase in the subject, in the order they are tried.
     *
     * @return list<array{keyword: string, mode: string, people: list<int>}>
     */
    public static function keywordRules(): array
    {
        return array_values(array_map(
            fn (array $rule): array => ['keyword' => (string) ($rule['keyword'] ?? '')] + self::clean($rule),
            array_filter((array) AppSetting::get('tickets.assignment.keywords', []), 'is_array'),
        ));
    }

    /**
     * @param  list<array{keyword: string, mode: string, people: list<int>}>  $rules
     */
    public static function saveKeywordRules(array $rules): void
    {
        AppSetting::put('tickets.assignment.keywords', array_values($rules));
    }

    /**
     * The person a new ticket in this category should go to, if a rule says so.
     */
    public static function pick(string $category): ?User
    {
        return self::pickFor(['category' => $category])['person'] ?? null;
    }

    /**
     * Who a new ticket should go to, and the rule that chose them ("IT & printers",
     * "‘New starter laptop’ form", "‘printer’ keyword"), trying the request form's
     * rule first, then subject words in order, then the category's rule.
     *
     * @param  array{category?: string, request_type_id?: int|string|null, subject?: string|null}  $ticket
     * @return array{person: User, rule: string}|null
     */
    public static function pickFor(array $ticket, ?User $requester = null): ?array
    {
        $candidates = [];
        $formId = (int) ($ticket['request_type_id'] ?? 0);
        if ($formId > 0 && isset(self::formRules()[$formId])) {
            $formName = TicketRequestType::whereKey($formId)->value('name');
            $candidates[] = [self::formRules()[$formId], "form.{$formId}", '‘'.($formName ?? "Form #{$formId}").'’ form'];
        }

        $subject = (string) ($ticket['subject'] ?? '');
        foreach (self::keywordRules() as $rule) {
            if (self::mentions($subject, $rule['keyword'])) {
                $candidates[] = [$rule, 'keyword.'.substr(md5(mb_strtolower($rule['keyword'])), 0, 16), "‘{$rule['keyword']}’ keyword"];
            }
        }

        $category = (string) ($ticket['category'] ?? 'general');
        if (isset(self::rules()[$category])) {
            $candidates[] = [self::rules()[$category], $category, Ticket::CATEGORIES[$category]];
        }

        foreach ($candidates as [$rule, $turnKey, $label]) {
            $person = self::pickBy($rule, $turnKey, $requester);
            if ($person !== null) {
                return ['person' => $person, 'rule' => $label];
            }
        }

        return null;
    }

    /**
     * Whether the subject has the word or phrase, in any case and as whole
     * words: "IT" is in "IT: new mouse" but not in "Kitchen".
     */
    private static function mentions(string $subject, string $keyword): bool
    {
        return $keyword !== ''
            && preg_match('/(?<![\pL\pM\pN])'.preg_quote($keyword, '/').'(?![\pL\pM\pN])/iu', $subject) === 1;
    }

    /**
     * @param  array{mode: string, people: list<int>}  $rule
     */
    private static function pickBy(array $rule, string $turnKey, ?User $requester): ?User
    {
        if ($rule['mode'] === 'off' || $rule['people'] === []) {
            return null;
        }

        $order = array_flip($rule['people']);
        /** @var Collection<int, User> $people */
        $people = User::withPermissionsLoaded(User::active()->with(['tags', 'department.tags'])->whereKey($rule['people'])->get())
            ->filter(fn (User $person): bool => $person->id !== $requester?->id && $person->hasPermission('tickets.edit') && ! $person->isAwayToday())
            ->sortBy(fn (User $person): int => $order[$person->id])
            ->values();
        if ($people->isEmpty()) {
            return null;
        }

        return match ($rule['mode']) {
            'turns' => self::nextInTurn($turnKey, $people, $order),
            'least_busy' => self::leastBusy($people),
            default => $people->first(),
        };
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array{mode: string, people: list<int>}
     */
    private static function clean(array $rule): array
    {
        return [
            'mode' => array_key_exists($rule['mode'] ?? '', self::MODES) ? $rule['mode'] : 'off',
            'people' => array_values(array_map('intval', (array) ($rule['people'] ?? []))),
        ];
    }

    /**
     * The next person after whoever had the last turn, even if that person can't be picked now.
     *
     * @param  Collection<int, User>  $people  in the rule's order
     * @param  array<int, int>  $order  each person's place in the rule, by id
     */
    private static function nextInTurn(string $turnKey, Collection $people, array $order): User
    {
        $key = "tickets.assignment.last.{$turnKey}";
        $last = (int) AppSetting::get($key, 0);
        $place = $order[$last] ?? -1;
        $next = $people->first(fn (User $person): bool => $order[$person->id] > $place) ?? $people->first();
        AppSetting::put($key, $next->id);

        return $next;
    }

    /**
     * @param  Collection<int, User>  $people
     */
    private static function leastBusy(Collection $people): User
    {
        $open = Ticket::query()->active()->whereIn('assignee_id', $people->modelKeys())
            ->selectRaw('assignee_id, count(*) as open_count')->groupBy('assignee_id')->pluck('open_count', 'assignee_id');

        return $people->sortBy(fn (User $person, int $index): array => [(int) ($open[$person->id] ?? 0), $index])->first();
    }
}
