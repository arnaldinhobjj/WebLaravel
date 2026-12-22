<?php

namespace App\Support;

use App\Models\CustomField;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Custom fields as extra columns of a list or an export: the fields, in
 * order, and what each record has in them, loaded in one go.
 */
class CustomFieldColumns
{
    /**
     * @param  Collection<int, CustomField>  $fields
     * @param  array<int|string, array<int, string>>  $stored  Stored values by record id, then field id.
     */
    public function __construct(public readonly Collection $fields, private readonly array $stored) {}

    /**
     * The fields' names, for a table head or the first row of an export.
     *
     * @return list<string>
     */
    public function headings(): array
    {
        return $this->fields->map(fn (CustomField $field): string => $field->label)->values()->all();
    }

    /**
     * What the record has in each field, as people read it ('' when empty).
     *
     * @return list<string>
     */
    public function valuesFor(Model $record): array
    {
        return $this->fields->map(fn (CustomField $field): string => $this->value($record, $field))->values()->all();
    }

    public function value(Model $record, CustomField $field): string
    {
        $stored = $this->stored[$record->getKey()][$field->id] ?? null;

        return $stored === null ? '' : $field->display($stored);
    }
}
