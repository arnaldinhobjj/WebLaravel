<?php

namespace App\Models;

use App\Enums\TicketPriority;
use Database\Factories\TicketRequestTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One entry in the request catalogue, such as "New starter laptop": a ticket
 * form with its own questions, category and priority.
 */
#[Fillable(['name', 'description', 'category', 'priority', 'fields', 'is_active'])]
class TicketRequestType extends Model
{
    /** @use HasFactory<TicketRequestTypeFactory> */
    use HasFactory;

    public const FIELD_TYPES = [
        'text' => 'Short answer',
        'long' => 'Long answer',
        'number' => 'Number',
        'date' => 'Date',
        'choice' => 'Choice',
        'yes/no' => 'Yes or no',
    ];

    public const MAX_FIELDS = 15;

    /**
     * Tickets live on their own connection (Oracle by default), see config/fortvale.php.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'is_active' => 'boolean',
            'priority' => TicketPriority::class,
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Reads the questions, one a line: "Label | type | choices | required",
     * e.g. "Laptop | choice | Standard, Developer | required".
     *
     * @return list<array{label: string, type: string, options: list<string>, required: bool}>
     *
     * @throws ValidationException
     */
    public static function parseFields(string $text): array
    {
        $fields = [];
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $text) ?: []), fn (string $line): bool => $line !== ''));
        if (count($lines) > self::MAX_FIELDS) {
            throw ValidationException::withMessages(['fields' => 'A form can have up to '.self::MAX_FIELDS.' questions.']);
        }

        foreach ($lines as $number => $line) {
            $parts = array_map('trim', explode('|', $line));
            $label = mb_substr($parts[0], 0, 80);
            $type = strtolower($parts[1] ?? 'text') ?: 'text';
            $options = array_values(array_unique(array_filter(array_map(fn (string $option): string => mb_substr(trim($option), 0, 80), explode(',', $parts[2] ?? '')))));
            $required = strtolower($parts[3] ?? ($type !== 'choice' ? ($parts[2] ?? '') : '')) === 'required';
            $where = 'Line '.($number + 1);

            if ($label === '') {
                throw ValidationException::withMessages(['fields' => "{$where} needs a question before the first |."]);
            }
            if (! array_key_exists($type, self::FIELD_TYPES)) {
                throw ValidationException::withMessages(['fields' => "{$where}: “{$type}” isn’t a type. Use ".implode(', ', array_keys(self::FIELD_TYPES)).'.']);
            }
            if ($type === 'choice' && count($options) < 2) {
                throw ValidationException::withMessages(['fields' => "{$where}: a choice needs at least two options, separated by commas."]);
            }

            $fields[] = ['label' => $label, 'type' => $type, 'options' => $type === 'choice' ? $options : [], 'required' => $required];
        }

        return $fields;
    }

    /**
     * The questions written back as the one-a-line text the form edits.
     */
    public function fieldsAsText(): string
    {
        return collect($this->fields ?? [])->map(fn (array $field): string => implode(' | ', array_filter([
            $field['label'],
            $field['type'],
            $field['type'] === 'choice' ? implode(', ', $field['options']) : null,
            $field['required'] ? 'required' : null,
        ])))->implode("\n");
    }

    /**
     * Validation rules for the answers, keyed "answers.0", "answers.1"…
     *
     * @return array<string, list<mixed>>
     */
    public function answerRules(): array
    {
        $rules = [];
        foreach ($this->fields ?? [] as $index => $field) {
            $rules["answers.{$index}"] = [
                $field['required'] ? 'required' : 'nullable',
                ...match ($field['type']) {
                    'long' => ['string', 'max:5000'],
                    'number' => ['numeric', 'max:1000000000'],
                    'date' => ['date_format:Y-m-d'],
                    'choice' => [Rule::in($field['options'])],
                    'yes/no' => [Rule::in(['yes', 'no'])],
                    default => ['string', 'max:500'],
                },
            ];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function answerNames(): array
    {
        return collect($this->fields ?? [])->mapWithKeys(fn (array $field, int $index): array => ["answers.{$index}" => mb_strtolower($field['label'])])->all();
    }

    /**
     * The answers as lines for the ticket's description.
     *
     * @param  array<int|string, mixed>  $answers
     */
    public function answersText(array $answers): string
    {
        return collect($this->fields ?? [])
            ->map(function (array $field, int $index) use ($answers): ?string {
                $answer = trim((string) ($answers[$index] ?? ''));
                if ($answer === '') {
                    return null;
                }
                $answer = match ($field['type']) {
                    'yes/no' => ucfirst($answer),
                    'date' => Carbon::parse($answer)->format('j M Y'),
                    default => $answer,
                };

                return "{$field['label']}: {$answer}";
            })
            ->filter()
            ->implode("\n");
    }
}
