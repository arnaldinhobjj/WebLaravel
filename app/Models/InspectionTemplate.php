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
     * One checklist item per line, blank lines and repeated items dropped.
     * A line starting with ">" is a follow-up to the item above it, asked
     * only when that item fails; "> pass:" or "> n/a:" ask it on that answer.
     *
     * @return list<string>
     */
    public static function itemsFromText(string $text): array
    {
        return collect(preg_split('/\R/', $text))
            ->map(function (string $line): string {
                $line = trim($line);
                $followUp = str_starts_with($line, '>');
                $line = trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s*/u', '', ltrim($line, '> ')));

                return $followUp && $line !== '' ? '> '.$line : $line;
            })
            ->filter()
            ->reduce(function (array $items, string $item): array {
                // A follow-up may repeat under different items; a main item may not.
                if (str_starts_with($item, '> ') || ! in_array($item, $items, true)) {
                    $items[] = $item;
                }

                return $items;
            }, []);
    }

    /**
     * A checklist line as its question and, for a follow-up, the answer to
     * the item above that makes it appear.
     *
     * @return array{question: string, show_when: string|null}
     */
    public static function parseItem(string $item): array
    {
        if (! str_starts_with($item, '>')) {
            return ['question' => $item, 'show_when' => null];
        }
        $item = trim(substr($item, 1));
        if (preg_match('~^(pass|fail|n/?a)\s*:\s*(.+)$~i', $item, $match)) {
            return ['question' => trim($match[2]), 'show_when' => str_replace('/', '', strtolower($match[1]))];
        }

        return ['question' => $item, 'show_when' => InspectionItem::FAIL];
    }
}
