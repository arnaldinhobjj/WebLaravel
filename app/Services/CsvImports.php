<?php

namespace App\Services;

use App\Models\Building;
use App\Models\Department;
use App\Models\Equipment;
use App\Models\PurchaseOrder;
use App\Models\TrainingCourse;
use App\Models\TrainingRecord;
use App\Models\User;
use App\Support\AccessLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adding many people, pieces of equipment or training records at once from a
 * spreadsheet saved as CSV. Every row is checked first; if any row has a
 * problem nothing is added, so a file can be fixed and uploaded again.
 *
 * People and equipment can also update records already here, when the
 * importer ticks it: a row whose email or asset tag is taken changes that
 * record instead of being refused. Empty cells leave a value as it is. An
 * import never sets anyone's tags or changes their department, since both
 * decide what they can do.
 */
class CsvImports
{
    /** The most rows one file may hold. */
    public const MAX_ROWS = 1000;

    /** @var array<string, array{label: string, permission: string, back: string, columns: array<string, array{required: bool, help: string, example: string}>}> */
    public const KINDS = [
        'people' => [
            'label' => 'People', 'permission' => 'people.create', 'back' => 'tags.index',
            'columns' => [
                'name' => ['required' => true, 'help' => 'Their full name.', 'example' => 'Sam Okafor'],
                'email' => ['required' => true, 'help' => 'Their work email; they sign in with it.', 'example' => 'sam.okafor@example.com'],
                'job_title' => ['required' => false, 'help' => 'Job title.', 'example' => 'Site manager'],
                'department' => ['required' => false, 'help' => 'The name of a department already set up. Not changed when updating someone already here: a department brings its tags, so change it on their page.', 'example' => 'Operations'],
                'manager_email' => ['required' => false, 'help' => 'Their manager’s email: someone already here or earlier in the file.', 'example' => ''],
                'started_on' => ['required' => false, 'help' => 'Start date, as 2026-01-31.', 'example' => '2026-01-05'],
            ],
        ],
        'equipment' => [
            'label' => 'Equipment', 'permission' => 'equipment.create', 'back' => 'equipment.index',
            'columns' => [
                'asset_tag' => ['required' => true, 'help' => 'Letters, numbers and dashes; no two the same.', 'example' => 'DRL-0042'],
                'name' => ['required' => true, 'help' => 'What it is.', 'example' => 'Cordless drill'],
                'category' => ['required' => true, 'help' => 'Tools, Vehicles, IT, Safety, Plant and machinery or Other.', 'example' => 'Tools'],
                'status' => ['required' => false, 'help' => 'In use, In store, In repair or Retired. Left empty, In store.', 'example' => 'In store'],
                'serial' => ['required' => false, 'help' => 'Serial number.', 'example' => 'SN12345'],
                'building' => ['required' => false, 'help' => 'The name of a building already set up.', 'example' => ''],
                'location' => ['required' => false, 'help' => 'Where in the building.', 'example' => 'Tool store'],
                'purchased_on' => ['required' => false, 'help' => 'Date bought, as 2026-01-31.', 'example' => '2026-03-01'],
                'purchase_cost' => ['required' => false, 'help' => 'What it cost, such as 149.99.', 'example' => '149.99'],
                'warranty_ends_on' => ['required' => false, 'help' => 'Date the warranty ends.', 'example' => '2028-03-01'],
                'notes' => ['required' => false, 'help' => 'Anything else.', 'example' => ''],
            ],
        ],
        'training' => [
            'label' => 'Training records', 'permission' => 'training.create', 'back' => 'training.index',
            'columns' => [
                'email' => ['required' => true, 'help' => 'The email of someone already here.', 'example' => 'sam.okafor@example.com'],
                'course' => ['required' => true, 'help' => 'The name of a course already set up.', 'example' => 'Fire marshal'],
                'completed_on' => ['required' => true, 'help' => 'Date they completed it, as 2026-01-31. When it runs out is worked out from the course.', 'example' => '2026-06-15'],
                'note' => ['required' => false, 'help' => 'Such as the certificate number.', 'example' => ''],
            ],
        ],
    ];

    /**
     * Kinds that can update records already here instead of refusing the
     * row: the column that finds the record, and the permission needed.
     *
     * @var array<string, array{column: string, permission: string}>
     */
    public const UPDATES = [
        'people' => ['column' => 'email', 'permission' => 'people.edit'],
        'equipment' => ['column' => 'asset_tag', 'permission' => 'equipment.edit'],
    ];

    /**
     * Whether this person may use an import of this kind to update records.
     */
    public static function mayUpdate(User $person, string $kind): bool
    {
        return isset(self::UPDATES[$kind]) && $person->can(self::UPDATES[$kind]['permission']);
    }

    /**
     * The kinds this person may import.
     *
     * @return array<string, array{label: string, permission: string, back: string, columns: array<string, array{required: bool, help: string, example: string}>}>
     */
    public static function for(User $person): array
    {
        return array_filter(self::KINDS, fn (array $kind): bool => $person->can($kind['permission']));
    }

    /**
     * Reads a CSV file into rows keyed by column, from its header line. A
     * header is matched loosely: "Job title" is job_title.
     *
     * @return array{rows: array<int, array<string, string>>, problems: list<string>}
     */
    public static function read(string $path, string $kind): array
    {
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        if (! is_array($header) || $header === [null]) {
            return ['rows' => [], 'problems' => ['The file is empty.']];
        }
        $header = array_map(fn ($name): string => Str::snake(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $name)) ?? ''), $header);
        $header = array_map(fn (string $name): string => preg_replace('/_+/', '_', $name) ?? $name, $header);
        $columns = self::KINDS[$kind]['columns'];
        $missing = array_keys(array_filter($columns, fn (array $column, string $name): bool => $column['required'] && ! in_array($name, $header, true), ARRAY_FILTER_USE_BOTH));
        if ($missing !== []) {
            fclose($handle);

            return ['rows' => [], 'problems' => ['The first line must name the columns. Missing: '.implode(', ', $missing).'.']];
        }

        $rows = [];
        $line = 1;
        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $line++;
            if ($values === [null] || implode('', array_map('trim', array_map('strval', $values))) === '') {
                continue;
            }
            if (count($rows) === self::MAX_ROWS) {
                fclose($handle);

                return ['rows' => [], 'problems' => ['The file has more than '.self::MAX_ROWS.' rows. Split it into smaller files.']];
            }
            $row = [];
            foreach ($header as $index => $name) {
                if (isset($columns[$name])) {
                    $row[$name] = trim((string) ($values[$index] ?? ''));
                }
            }
            $rows[$line] = $row;
        }
        fclose($handle);

        return ['rows' => $rows, 'problems' => $rows === [] ? ['There are no rows under the header.'] : []];
    }

    /**
     * Checks every row and turns it into what would be saved. Problems are
     * keyed by line number in the file. With $updateExisting, a row for a
     * record already here gets its id under "existing".
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array{ready: array<int, array<string, mixed>>, problems: array<int, list<string>>}
     */
    public function check(string $kind, array $rows, bool $updateExisting = false): array
    {
        $ready = [];
        $problems = [];
        $seen = [];
        foreach ($rows as $line => $row) {
            $result = $this->{'check'.Str::studly($kind)}($row, $seen, $updateExisting && isset(self::UPDATES[$kind]));
            if ($result['problems'] !== []) {
                $problems[$line] = $result['problems'];
            } else {
                $ready[$line] = $result['values'];
            }
        }

        if ($kind === 'people' && $updateExisting && $problems === []) {
            $problems = $this->reportingLoops($ready);
        }

        return ['ready' => $ready, 'problems' => $problems];
    }

    /**
     * Rows that would leave someone reporting to themselves once the whole
     * file is saved, whatever order its rows are in.
     *
     * @param  array<int, array<string, mixed>>  $ready
     * @return array<int, list<string>>
     */
    private function reportingLoops(array $ready): array
    {
        $people = User::get(['id', 'email', 'manager_id']);
        $emails = $people->pluck('email', 'id');
        $managers = $people->mapWithKeys(fn (User $person): array => [$person->email => $emails[$person->manager_id] ?? null])->all();
        foreach ($ready as $values) {
            $managers[$values['email']] = $values['manager_email'] ?? $managers[$values['email']] ?? null;
        }

        $problems = [];
        foreach ($ready as $line => $values) {
            $above = $values['manager_email'];
            $seen = [];
            while ($above !== null && $above !== $values['email'] && ! isset($seen[$above])) {
                $seen[$above] = true;
                $above = $managers[$above] ?? null;
            }
            if ($above === $values['email']) {
                $problems[$line] = ["{$values['manager_email']} already reports to {$values['name']}, so can’t be their manager."];
            }
        }

        return $problems;
    }

    /**
     * Saves rows that passed check(), all or none.
     *
     * @param  array<int, array<string, mixed>>  $ready
     * @return array{created: list<User|Equipment|TrainingRecord>, updated: list<User|Equipment>}
     */
    public function save(string $kind, array $ready, User $me): array
    {
        return DB::connection(config('fortvale.connections.people'))->transaction(function () use ($kind, $ready, $me): array {
            $people = [];
            $saved = ['created' => [], 'updated' => []];
            foreach ($ready as $values) {
                $existing = $values['existing'] ?? null;
                unset($values['existing']);
                if ($existing !== null) {
                    $saved['updated'][] = match ($kind) {
                        'people' => $people[$values['email']] = $this->updatePerson($existing, $values, $people, $me),
                        'equipment' => $this->updateEquipment($existing, $values),
                    };

                    continue;
                }
                $saved['created'][] = match ($kind) {
                    'people' => $people[$values['email']] = $this->savePerson($values, $people, $me),
                    'equipment' => Equipment::create($values),
                    'training' => TrainingRecord::create($values + ['recorded_by_id' => $me->id]),
                };
            }

            return $saved;
        });
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen  emails earlier in the file
     * @return array{values: array<string, mixed>, problems: list<string>}
     */
    private function checkPeople(array $row, array &$seen, bool $updateExisting): array
    {
        $row['email'] = mb_strtolower($row['email'] ?? '');
        $row['manager_email'] = mb_strtolower($row['manager_email'] ?? '');
        $existing = $updateExisting && $row['email'] !== '' ? User::where('email', $row['email'])->value('id') : null;
        $problems = $this->problems($row, [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', ...($existing === null ? [Rule::unique(User::class, 'email')] : [])],
            'job_title' => ['nullable', 'string', 'max:80'],
            'started_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.today()->addYear()->toDateString()],
        ], ['email.unique' => 'Someone already has the email :input.']);
        if (isset($seen[$row['email']])) {
            $problems[] = "{$row['email']} is in the file twice.";
        }
        // Someone already here keeps their department; see the class comment.
        $department = $existing !== null ? null : $this->lookUp($row['department'] ?? '', fn (string $name) => Department::whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id'), 'department', $problems);
        $managerEmail = $row['manager_email'];
        if ($managerEmail !== '' && ! isset($seen[$managerEmail]) && ! User::where('email', $managerEmail)->exists()) {
            $problems[] = "There’s nobody with the email {$managerEmail} to be their manager.";
        }
        if ($managerEmail !== '' && $managerEmail === $row['email']) {
            $problems[] = 'Someone can’t be their own manager.';
        }
        $seen[$row['email']] = true;

        $values = [
            'name' => $row['name'] ?? '', 'email' => $row['email'], 'job_title' => ($row['job_title'] ?? '') ?: null,
            'department_id' => $department, 'manager_email' => $managerEmail ?: null, 'started_on' => ($row['started_on'] ?? '') ?: null,
        ];
        if ($existing !== null) {
            unset($values['department_id']);
            $values['existing'] = (int) $existing;
        }

        return ['problems' => $problems, 'values' => $values];
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen  asset tags earlier in the file
     * @return array{values: array<string, mixed>, problems: list<string>}
     */
    private function checkEquipment(array $row, array &$seen, bool $updateExisting): array
    {
        $row['asset_tag'] = strtoupper($row['asset_tag'] ?? '');
        $existing = $updateExisting && $row['asset_tag'] !== '' ? Equipment::where('asset_tag', $row['asset_tag'])->first() : null;
        $row['category'] = $this->choice($row['category'] ?? '', Equipment::CATEGORIES);
        // Updating, an empty status leaves it as it is.
        $row['status'] = ($row['status'] ?? '') === '' ? ($existing === null ? 'in_store' : '') : $this->choice($row['status'], Equipment::STATUSES);
        $problems = $this->problems($row, [
            'asset_tag' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/', ...($existing === null ? [Rule::unique(Equipment::class, 'asset_tag')] : [])],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Equipment::CATEGORIES))],
            'status' => [$existing === null ? 'required' : 'nullable', Rule::in(array_keys(Equipment::STATUSES))],
            'serial' => ['nullable', 'string', 'max:80'],
            'location' => ['nullable', 'string', 'max:120'],
            'purchased_on' => ['nullable', 'date_format:Y-m-d'],
            'purchase_cost' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'warranty_ends_on' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ], [
            'asset_tag.unique' => 'Another piece of equipment has the asset tag :input.',
            'asset_tag.regex' => 'Asset tags use letters, numbers and dashes only.',
            'category.in' => 'The category must be one of: '.implode(', ', Equipment::CATEGORIES).'.',
            'status.in' => 'The status must be one of: '.implode(', ', Equipment::STATUSES).'.',
        ]);
        if (isset($seen[$row['asset_tag']])) {
            $problems[] = "{$row['asset_tag']} is in the file twice.";
        }
        $seen[$row['asset_tag']] = true;
        if ($existing?->disposed_on !== null && ! in_array($row['status'], ['', 'retired'], true)) {
            $problems[] = "{$row['asset_tag']} has been disposed of, so its status has to stay Retired.";
        }
        if ($existing !== null && $problems === []) {
            $problems = $this->equipmentClashes($existing, $row);
        }
        $building = $this->lookUp($row['building'] ?? '', fn (string $name) => Building::whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id'), 'building', $problems);

        return ['problems' => $problems, 'values' => [
            'asset_tag' => $row['asset_tag'], 'name' => $row['name'] ?? '', 'category' => $row['category'], 'status' => $row['status'],
            'serial' => ($row['serial'] ?? '') ?: null, 'building_id' => $building, 'location' => ($row['location'] ?? '') ?: null,
            'purchased_on' => ($row['purchased_on'] ?? '') ?: null, 'warranty_ends_on' => ($row['warranty_ends_on'] ?? '') ?: null,
            'purchase_cost_cents' => ($row['purchase_cost'] ?? '') === '' ? null : PurchaseOrder::parseCents($row['purchase_cost']),
            'notes' => ($row['notes'] ?? '') ?: null,
        ] + ($existing === null ? [] : ['existing' => $existing->id])];
    }

    /**
     * New values that don't fit the ones kept, by the rules of the edit form.
     *
     * @param  array<string, string>  $row
     * @return list<string>
     */
    private function equipmentClashes(Equipment $existing, array $row): array
    {
        $problems = [];
        $purchased = ($row['purchased_on'] ?? '') ?: $existing->purchased_on?->toDateString();
        $warrantyEnds = ($row['warranty_ends_on'] ?? '') ?: $existing->warranty_ends_on?->toDateString();
        $changesDates = ($row['purchased_on'] ?? '').($row['warranty_ends_on'] ?? '') !== '';
        if ($changesDates && $purchased !== null && $warrantyEnds !== null && $warrantyEnds < $purchased) {
            $problems[] = "The warranty would end ({$warrantyEnds}) before it was bought ({$purchased}).";
        }
        if (($row['purchased_on'] ?? '') !== '' && $existing->disposed_on !== null && $existing->disposed_on->toDateString() < $purchased) {
            $problems[] = "It was disposed of on {$existing->disposed_on->toDateString()}, before that purchase date.";
        }
        if (($row['purchase_cost'] ?? '') !== '' && $existing->residual_cents !== null && PurchaseOrder::parseCents($row['purchase_cost']) < $existing->residual_cents) {
            $problems[] = 'The cost can’t be less than its residual value.';
        }

        return $problems;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, true>  $seen  unused: the same course twice is two completions
     * @param  bool  $updateExisting  unused: training records are always added
     * @return array{values: array<string, mixed>, problems: list<string>}
     */
    private function checkTraining(array $row, array &$seen, bool $updateExisting): array
    {
        $problems = $this->problems($row, [
            'email' => ['required', 'email'],
            'course' => ['required', 'string'],
            'completed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:'.today()->subYears(50)->toDateString()],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $person = ($row['email'] ?? '') === '' ? null : User::where('email', mb_strtolower($row['email']))->first(['id']);
        if (($row['email'] ?? '') !== '' && $person === null) {
            $problems[] = "There’s nobody with the email {$row['email']}.";
        }
        $course = ($row['course'] ?? '') === '' ? null : TrainingCourse::whereRaw('lower(name) = ?', [mb_strtolower($row['course'])])->first();
        if (($row['course'] ?? '') !== '' && $course === null) {
            $problems[] = "There’s no course called {$row['course']}.";
        }
        if ($problems !== []) {
            return ['problems' => $problems, 'values' => []];
        }
        $completedOn = Carbon::createFromFormat('!Y-m-d', $row['completed_on']);

        return ['problems' => [], 'values' => [
            'user_id' => $person->id, 'training_course_id' => $course->id, 'completed_on' => $completedOn,
            'expires_on' => $course->expiryFor($completedOn), 'note' => ($row['note'] ?? '') ?: null,
        ]];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, User>  $created  people added earlier in this file
     */
    private function savePerson(array $values, array $created, User $me): User
    {
        $managerEmail = $values['manager_email'];
        unset($values['manager_email']);
        // Nobody knows this password: they set their own with "Forgot password" or an invite.
        $person = User::create($values + [
            'password' => Str::random(40),
            'manager_id' => $managerEmail === null ? null : ($created[$managerEmail] ?? User::where('email', $managerEmail)->first())?->id,
        ]);
        AccessLog::record('created', $person, ['Added from a CSV import'], $me);

        return $person;
    }

    /**
     * Changes someone already here: the cells filled in, never their email,
     * department or tags.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, User>  $people  people added or updated earlier in this file
     */
    private function updatePerson(int $id, array $values, array $people, User $me): User
    {
        $person = User::findOrFail($id);
        $managerEmail = $values['manager_email'];
        unset($values['manager_email'], $values['email'], $values['department_id']);
        $person->fill(array_filter($values, fn ($value): bool => $value !== null));
        if ($managerEmail !== null) {
            $manager = $people[$managerEmail] ?? User::where('email', $managerEmail)->firstOrFail();
            $person->manager_id = $manager->id;
        }

        $details = [];
        foreach (['name' => 'Name', 'job_title' => 'Job title', 'started_on' => 'Start date'] as $attribute => $label) {
            if ($person->isDirty($attribute)) {
                $details[] = "{$label} changed";
            }
        }
        if ($person->isDirty('manager_id')) {
            $details[] = 'Reports to: '.User::find($person->manager_id)?->name;
        }
        $person->save();
        if ($details !== []) {
            AccessLog::record('updated', $person, [...$details, 'Updated from a CSV import'], $me);
        }

        return $person;
    }

    /**
     * Changes a piece of equipment already here: the cells filled in.
     *
     * @param  array<string, mixed>  $values
     */
    private function updateEquipment(int $id, array $values): Equipment
    {
        $equipment = Equipment::findOrFail($id);
        $equipment->update(array_filter($values, fn ($value): bool => $value !== null && $value !== ''));

        return $equipment;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return list<string>
     */
    private function problems(array $row, array $rules, array $messages = []): array
    {
        return Validator::make($row, $rules, $messages)->errors()->all();
    }

    /**
     * A value matched to a key or a label, case ignored: "plant and machinery" is plant.
     *
     * @param  array<string, string>  $choices
     */
    private function choice(string $value, array $choices): string
    {
        foreach ($choices as $key => $label) {
            if (in_array(mb_strtolower($value), [$key, mb_strtolower($label)], true)) {
                return $key;
            }
        }

        return $value;
    }

    /**
     * @param  callable(string): mixed  $find
     * @param  list<string>  $problems
     */
    private function lookUp(string $name, callable $find, string $what, array &$problems): ?int
    {
        if ($name === '') {
            return null;
        }
        $id = $find($name);
        if ($id === null) {
            $problems[] = "There’s no {$what} called {$name}.";
        }

        return $id === null ? null : (int) $id;
    }
}
