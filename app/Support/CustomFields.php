<?php

namespace App\Support;

use App\Models\Building;
use App\Models\Contract;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\Equipment;
use App\Models\Supplier;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Fields admins add to a kind of record without code (Settings → Custom
 * fields). Each area's form shows them under "More details", its page
 * lists what was filled in, and the values stay when a record is deleted
 * so the recycle bin can bring them back with it.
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
