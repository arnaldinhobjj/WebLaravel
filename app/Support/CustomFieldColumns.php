<?php

namespace App\Support;

use App\Models\CustomField;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Custom fields as extra columns of a list or an export: the fields, in
 * order, and what each record has in them, loaded in one go.
 */
class CustomFieldColumns
{
    /** Most characters of a value a list shows. */
    private const LIST_LENGTH = 80;

    /**
     * @param  Collection<int, CustomField>  $fields
     * @param  array<int|string, array<int, string>>  $stored  Stored values by record id, then field id.
     */
    public function __construct(public readonly Collection $fields, private readonly array $stored) {}

    /**
     * The fields' names for the first row of an export. Admins write them, so
     * they are made safe for spreadsheets like any other cell.
     *
     * @return list<string>
     */
    public function exportHeadings(): array
    {
        return $this->fields->map(fn (CustomField $field): string => Csv::safe($field->label))->values()->all();
    }

    /**
     * What the record has in each field, for an export: dates as 2026-03-04
     * like the built-in columns, numbers as numbers (so -18 still adds up),
     * and the rest made safe for spreadsheets.
     *
     * @return list<string|int|float>
     */
    public function exportValuesFor(Model $record): array
    {
        return $this->fields->map(function (CustomField $field) use ($record): string|int|float {
            $stored = $this->stored[$record->getKey()][$field->id] ?? '';

            return match (true) {
                $stored === '' => '',
                $field->type === 'number' && is_numeric($stored) => $stored + 0,
                $field->type === 'date' => Csv::safe($stored),
                default => Csv::safe($field->display($stored)),
            };
        })->values()->all();
    }

    /** What the record has in the field, as people read it ('' when empty). */
    public function value(Model $record, CustomField $field): string
    {
        $stored = $this->stored[$record->getKey()][$field->id] ?? null;

        return $stored === null ? '' : $field->display($stored);
    }

    /** The value cut to fit a list; the record's own page has all of it. */
    public function listValue(Model $record, CustomField $field): string
    {
        return Str::limit($this->value($record, $field), self::LIST_LENGTH);
    }
}
