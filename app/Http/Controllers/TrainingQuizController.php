<?php

namespace App\Http\Controllers;

use App\Models\TrainingCourse;
use App\Models\TrainingQuizAttempt;
use App\Models\TrainingRecord;
use App\Support\CurrentUser;
use App\Support\TrainingQuiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Course quizzes: training administrators write the questions and the pass
 * mark; anyone takes a quiz, and passing records the course as done for them.
 */
class TrainingQuizController extends Controller
{
    /** Goes at one quiz a day, so answers can't be found by trying them all. */
    public const ATTEMPTS_PER_DAY = 3;

    public function index(): View
    {
        $me = CurrentUser::get();
        $courses = TrainingCourse::withQuiz()->orderBy('name')->get()->filter->hasQuiz()->values();

        return view('training.quizzes', [
            'courses' => $courses,
            'latest' => TrainingController::latestRecords([$me->id])->keyBy('training_course_id'),
        ]);
    }

    public function show(TrainingCourse $course): View
    {
        abort_unless($course->hasQuiz(), 404);
        $me = CurrentUser::get();

        return view('training.quiz', [
            'course' => $course,
            'attemptsLeft' => $this->attemptsLeft($course, $me->id),
            'result' => session('quiz_result'),
        ]);
    }

    public function submit(Request $request, TrainingCourse $course): RedirectResponse
    {
        abort_unless($course->hasQuiz(), 404);
        $me = CurrentUser::get();
        if ($this->attemptsLeft($course, $me->id) === 0) {
            throw ValidationException::withMessages(['answers' => 'That’s '.self::ATTEMPTS_PER_DAY.' goes today. Try again tomorrow.']);
        }
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:'.(TrainingQuiz::MAX_OPTIONS - 1)]]);

        ['score' => $score, 'wrong' => $wrong] = TrainingQuiz::mark($course->quiz_questions, $data['answers'] ?? []);
        $passed = $score >= $course->quiz_pass_mark;
        TrainingQuizAttempt::create(['user_id' => $me->id, 'training_course_id' => $course->id, 'score' => $score, 'passed' => $passed]);

        if ($passed) {
            $today = Carbon::today();
            TrainingRecord::create([
                'user_id' => $me->id,
                'training_course_id' => $course->id,
                'completed_on' => $today,
                'expires_on' => $course->expiryFor($today),
                'note' => "Passed the quiz with {$score}%",
                'recorded_by_id' => $me->id,
            ]);
        }

        return redirect()->route('quizzes.show', $course)->with('quiz_result', ['score' => $score, 'passed' => $passed, 'wrong' => $wrong]);
    }

    public function edit(TrainingCourse $course): View
    {
        return view('training.quiz-edit', [
            'course' => $course,
            'text' => TrainingQuiz::toText($course->quiz_questions ?? []),
            'attempts' => $course->quizAttempts()->with('user')->latest()->limit(20)->get(),
        ]);
    }

    /**
     * Saves the questions and pass mark. No questions turns the quiz off.
     */
    public function update(Request $request, TrainingCourse $course): RedirectResponse
    {
        $data = $request->validate([
            'questions' => ['nullable', 'string', 'max:30000'],
            'pass_mark' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $parsed = TrainingQuiz::parse((string) ($data['questions'] ?? ''));
        if ($parsed['errors'] !== []) {
            throw ValidationException::withMessages(['questions' => $parsed['errors']]);
        }

        $course->update($parsed['questions'] === []
            ? ['quiz_questions' => null, 'quiz_pass_mark' => null]
            : ['quiz_questions' => $parsed['questions'], 'quiz_pass_mark' => (int) $data['pass_mark']]);

        return redirect()->route('training.quiz.edit', $course)->with('status', $parsed['questions'] === []
            ? "{$course->name} has no quiz."
            : 'Saved '.count($parsed['questions']).' '.str('question')->plural(count($parsed['questions'])).'. People pass with '.$data['pass_mark'].'% or more.');
    }

    private function attemptsLeft(TrainingCourse $course, int $userId): int
    {
        $today = $course->quizAttempts()->where('user_id', $userId)->where('created_at', '>=', today())->count();

        return max(0, self::ATTEMPTS_PER_DAY - $today);
    }
}
