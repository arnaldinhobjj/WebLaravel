<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Contract;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Equipment;
use App\Models\Supplier;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Fields admins add to a kind of record without code (Settings → Custom
 * fields). Each area's form shows them under "More details", its page
 * lists what was filled in, its list's search looks in them, fields marked
 * "show in the list" get a column there, and its exports carry them all.
 * The values stay when a record is deleted so the recycle bin can bring
 * them back with it.
 */
class CustomFields
{
    /**
     * Kinds of record that can have custom fields.
     *
     * @var array<string, array{label: string, model: class-string<Model>}>
     */
    public const AREAS = [
        'equipment' => ['label' => 'Equipment', 'model' => Equipment::class],
        'suppliers' => ['label' => 'Suppliers', 'model' => Supplier::class],
        'vehicles' => ['label' => 'Fleet vehicles', 'model' => Vehicle::class],
        'buildings' => ['label' => 'Buildings', 'model' => Building::class],
        'contracts' => ['label' => 'Contracts', 'model' => Contract::class],
    ];

    /** Most fields one kind of record can have. */
    public const MAX_PER_AREA = 30;

    /** Month names as people type them in a search. */
    private const MONTHS = [
        'jan' => 1, 'january' => 1, 'feb' => 2, 'february' => 2, 'mar' => 3, 'march' => 3, 'apr' => 4, 'april' => 4,
        'may' => 5, 'jun' => 6, 'june' => 6, 'jul' => 7, 'july' => 7, 'aug' => 8, 'august' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9, 'oct' => 10, 'october' => 10, 'nov' => 11, 'november' => 11, 'dec' => 12, 'december' => 12,
    ];

    /** Above this many records, columns load every value of the area rather than list the record ids. */
    private const MAX_IDS_PER_QUERY = 1000;

    /**
     * @return Collection<int, CustomField>
     */
    public static function fields(string $area): Collection
    {
        return CustomField::where('area', $area)->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Validation rules for the "custom" part of an area's form.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(string $area): array
    {
        $rules = ['custom' => ['array']];
        foreach (self::fields($area) as $field) {
            $presence = $field->is_required && $field->type !== 'yes_no' ? 'required' : 'nullable';
            $rules["custom.{$field->id}"] = [$presence, ...match ($field->type) {
                'number' => ['numeric', 'between:-999999999,999999999'],
                'date' => ['date_format:Y-m-d'],
                'choice' => [Rule::in($field->choices())],
                'yes_no' => [Rule::in(['0', '1'])],
                default => ['string', 'max:500'],
            }];
        }

        return $rules;
    }

    /**
     * Names used in error messages, like "The Warranty provider field…".
     *
     * @return array<string, string>
     */
    public static function attributes(string $area): array
    {
        return self::fields($area)->mapWithKeys(fn (CustomField $field): array => ["custom.{$field->id}" => $field->label])->all();
    }

    /**
     * Saves what was filled in; an emptied field is removed.
     *
     * @param  array<int|string, mixed>  $values  The validated "custom" input.
     */
    public static function save(string $area, Model $record, array $values): void
    {
        foreach (self::fields($area) as $field) {
            $value = $values[$field->id] ?? null;
            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '') {
                CustomFieldValue::where('custom_field_id', $field->id)->where('record_id', $record->getKey())->delete();

                continue;
            }

            CustomFieldValue::updateOrCreate(
                ['custom_field_id' => $field->id, 'record_id' => $record->getKey()],
                ['value' => (string) $value],
            );
        }
    }

    /**
     * Each field of the area with this record's stored value, for the form.
     *
     * @return list<array{field: CustomField, value: string}>
     */
    public static function forForm(string $area, ?Model $record): array
    {
        $stored = self::storedFor($area, $record);

        return self::fields($area)->map(fn (CustomField $field): array => [
            'field' => $field,
            'value' => (string) old("custom.{$field->id}", $stored[$field->id] ?? ''),
        ])->all();
    }

    /**
     * What was filled in on this record, in field order.
     *
     * @return list<array{label: string, value: string}>
     */
    public static function filledIn(string $area, Model $record): array
    {
        $stored = self::storedFor($area, $record);

        return self::fields($area)
            ->filter(fn (CustomField $field): bool => isset($stored[$field->id]))
            ->map(fn (CustomField $field): array => ['label' => $field->label, 'value' => $field->display($stored[$field->id])])
            ->values()
            ->all();
    }

    /**
     * Columns for a list: the area's fields marked "show in the list".
     *
     * @param  iterable<int, Model>  $records
     */
    public static function listColumns(string $area, iterable $records): CustomFieldColumns
    {
        return self::columns(self::fields($area)->where('show_in_list', true)->values(), $records);
    }

    /**
     * Columns for an export: every field of the area.
     *
     * @param  iterable<int, Model>  $records
     */
    public static function exportColumns(string $area, iterable $records): CustomFieldColumns
    {
        return self::columns(self::fields($area), $records);
    }

    /**
     * Adds "or a custom field of the area contains this" to a list's search.
     * Yes-or-no fields are left out: their stored 0 and 1 would match numbers.
     * Dates are also found as they are shown (4 Mar 2026, Mar 2026) or as 04/03/2026.
     *
     * @param  Builder<Model>  $match  The search's grouped where.
     * @return Builder<Model>
     */
    public static function orWhereValueLike(Builder $match, string $area, string $term): Builder
    {
        $day = self::storedDate($term);

        return $match->orWhereIn($match->qualifyColumn($match->getModel()->getKeyName()), CustomFieldValue::query()
            ->select('record_id')
            ->where(fn (Builder $value) => $value
                ->where(fn (Builder $text) => $text
                    ->whereIn('custom_field_id', CustomField::where('area', $area)->where('type', '!=', 'yes_no')->select('id'))
                    ->whereRaw('lower(value) like ? escape \'!\'', [Like::contains(mb_strtolower($term))]))
                ->when($day !== null, fn (Builder $value) => $value->orWhere(fn (Builder $date) => $date
                    ->whereIn('custom_field_id', CustomField::where('area', $area)->where('type', 'date')->select('id'))
                    ->where('value', 'like', $day.'%')))));
    }

    /**
     * A typed date the way date fields store it: "4 Mar 2026" is 2026-03-04
     * and "Mar 2026" is 2026-03. Null when the term is not a date.
     */
    private static function storedDate(string $term): ?string
    {
        $term = mb_strtolower(trim($term));
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/D', $term, $typed) === 1) {
            [$day, $month, $year] = [(int) $typed[1], (int) $typed[2], (int) $typed[3]];
        } elseif (preg_match('/^(?:(\d{1,2}) )?([a-z]{3,9}) (\d{4})$/D', $term, $typed) === 1) {
            [$day, $month, $year] = [$typed[1] === '' ? null : (int) $typed[1], self::MONTHS[$typed[2]] ?? 0, (int) $typed[3]];
        } else {
            return null;
        }

        if (! checkdate($month, $day ?? 1, $year)) {
            return null;
        }

        return $day === null ? sprintf('%04d-%02d', $year, $month) : sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /**
     * @param  Collection<int, CustomField>  $fields
     * @param  iterable<int, Model>  $records
     */
    private static function columns(Collection $fields, iterable $records): CustomFieldColumns
    {
        $ids = collect($records)->map(fn (Model $record): mixed => $record->getKey())->unique()->values();
        if ($fields->isEmpty() || $ids->isEmpty()) {
            return new CustomFieldColumns($fields, []);
        }

        $stored = [];
        CustomFieldValue::query()
            ->whereIn('custom_field_id', $fields->modelKeys())
            ->when($ids->count() <= self::MAX_IDS_PER_QUERY, fn ($query) => $query->whereIn('record_id', $ids->all()))
            ->get(['custom_field_id', 'record_id', 'value'])
            ->each(function (CustomFieldValue $value) use (&$stored): void {
                $stored[$value->record_id][$value->custom_field_id] = $value->value;
            });

        return new CustomFieldColumns($fields, $stored);
    }

    /**
     * @return array<int, string>
     */
    private static function storedFor(string $area, ?Model $record): array
    {
        if ($record === null || ! $record->exists) {
            return [];
        }

        return CustomFieldValue::query()
            ->whereIn('custom_field_id', CustomField::where('area', $area)->select('id'))
            ->where('record_id', $record->getKey())
            ->pluck('value', 'custom_field_id')
            ->all();
    }
}
