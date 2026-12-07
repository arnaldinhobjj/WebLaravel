<?php

namespace App\Models;

use Database\Factories\InspectionTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A checklist to inspect against, such as a monthly first aid kit check.
 * Changing it doesn't change inspections already started from it.
 */
#[Fillable(['name', 'description', 'items'])]
class InspectionTemplate extends Model
{
    /** @use HasFactory<InspectionTemplateFactory> */
    use HasFactory;

    public const MAX_ITEMS = 60;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    /**
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class);
    }

    /**
     * One checklist item per line, blank lines and repeats dropped.
     *
     * @return list<string>
     */
    public static function itemsFromText(string $text): array
    {
        return collect(preg_split('/\R/', $text))
            ->map(fn (string $line): string => trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', $line)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
