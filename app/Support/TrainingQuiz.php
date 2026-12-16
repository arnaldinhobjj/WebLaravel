<?php

namespace App\Support;

/**
 * A course's quiz written as plain text, one question per block:
 *
 *     Where is the nearest fire exit?
 *     * Through the canteen
 *     - Down the lift
 *     - Out the window
 *
 * The question comes first; answers start with "*" (right) or "-" (wrong);
 * a blank line starts the next question.
 */
class TrainingQuiz
{
    public const MAX_QUESTIONS = 50;

    public const MAX_OPTIONS = 6;

    /**
     * @return array{questions: list<array{question: string, options: list<string>, answer: int}>, errors: list<string>}
     */
    public static function parse(string $text): array
    {
        $questions = [];
        $errors = [];
        $blocks = preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $text))) ?: [];

        foreach (array_filter($blocks, fn (string $block): bool => trim($block) !== '') as $block) {
            $number = count($questions) + 1;
            $question = '';
            $options = [];
            $answers = [];
            foreach (explode("\n", trim($block)) as $line) {
                $line = trim($line);
                if (preg_match('/^([*-])\s*(.+)$/u', $line, $match)) {
                    if ($match[1] === '*') {
                        $answers[] = count($options);
                    }
                    $options[] = mb_substr($match[2], 0, 300);
                } elseif ($options === []) {
                    $question = trim($question.' '.$line);
                } else {
                    $errors[] = "Question {$number}: put the question before its answers.";
                }
            }

            $problem = match (true) {
                $question === '' => "Question {$number} has no question text.",
                count($options) < 2 => "Question {$number} needs at least two answers.",
                count($options) > self::MAX_OPTIONS => "Question {$number} has more than ".self::MAX_OPTIONS.' answers.',
                count($answers) !== 1 => "Question {$number} needs exactly one right answer, marked with *.",
                default => null,
            };
            if ($problem !== null) {
                $errors[] = $problem;
            }
            $questions[] = ['question' => mb_substr($question, 0, 500), 'options' => $options, 'answer' => $answers[0] ?? 0];
        }

        if (count($questions) > self::MAX_QUESTIONS) {
            $errors[] = 'A quiz can have at most '.self::MAX_QUESTIONS.' questions.';
        }

        return ['questions' => $questions, 'errors' => array_values(array_unique($errors))];
    }

    /**
     * The questions back as text, for editing.
     *
     * @param  list<array{question: string, options: list<string>, answer: int}>  $questions
     */
    public static function toText(array $questions): string
    {
        return collect($questions)->map(fn (array $question): string => $question['question']."\n".collect($question['options'])
            ->map(fn (string $option, int $index): string => ($index === $question['answer'] ? '* ' : '- ').$option)->implode("\n"))
            ->implode("\n\n");
    }

    /**
     * The score in percent, and which questions (numbered from 1) were wrong.
     *
     * @param  list<array{question: string, options: list<string>, answer: int}>  $questions
     * @param  array<int|string, mixed>  $answers  question index => chosen option index
     * @return array{score: int, wrong: list<int>}
     */
    public static function mark(array $questions, array $answers): array
    {
        $wrong = [];
        foreach ($questions as $index => $question) {
            $chosen = $answers[$index] ?? null;
            if (! is_numeric($chosen) || (int) $chosen !== $question['answer']) {
                $wrong[] = $index + 1;
            }
        }
        $total = count($questions);

        return ['score' => $total === 0 ? 0 : (int) floor(($total - count($wrong)) / $total * 100), 'wrong' => $wrong];
    }
}
