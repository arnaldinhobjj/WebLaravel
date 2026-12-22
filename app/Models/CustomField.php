<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A field an admin added to one kind of record, see App\Support\CustomFields.
 */
#[Fillable(['area', 'label', 'type', 'options', 'is_required', 'show_in_list', 'position'])]
class CustomField extends Model
{
    /** @var array<string, string> */
    public const TYPES = ['text' => 'Text', 'number' => 'Number', 'date' => 'Date', 'choice' => 'Pick from a list', 'yes_no' => 'Yes or no'];

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'show_in_list' => 'boolean', 'position' => 'integer'];
    }

    /**
     * @return HasMany<CustomFieldValue, $this>
     */
    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    /**
     * The choices of a "pick from a list" field, one per line.
     *
     * @return list<string>
     */
    public function choices(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->options) ?: [])));
    }

    /** The stored value as people read it. */
    public function display(string $value): string
    {
        return match ($this->type) {
            'yes_no' => $value === '1' ? 'Yes' : 'No',
            'date' => rescue(fn (): string => Carbon::parse($value)->format('j M Y'), $value, false),
            default => $value,
        };
    }
}
