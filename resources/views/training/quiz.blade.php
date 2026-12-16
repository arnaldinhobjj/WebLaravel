@extends('layouts.app')

@section('title', "{$course->name} quiz")

@section('content')
    <a href="{{ route('quizzes.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Quizzes</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $course->name }} quiz</h2>
            <p class="page-sub">{{ count($course->quiz_questions) }} {{ Str::plural('question', count($course->quiz_questions)) }}. You pass with {{ $course->quiz_pass_mark }}% or more, and it’s recorded as done.</p>
        </div>
    </div>

    @if ($result)
        <div @class(['card', 'quiz-result', 'is-passed' => $result['passed']]) role="status">
            <p class="quiz-score">{{ $result['score'] }}%</p>
            @if ($result['passed'])
                <p><strong>You passed.</strong> {{ $course->name }} is recorded as done today.</p>
            @else
                <p><strong>Not this time.</strong> You need {{ $course->quiz_pass_mark }}%.</p>
            @endif
            @if ($result['wrong'])
                <p class="muted">Not right: {{ count($result['wrong']) === 1 ? 'question' : 'questions' }} {{ implode(', ', $result['wrong']) }}.</p>
            @endif
        </div>
    @endif

    @error('answers') <p class="notice notice-warning">{{ $message }}</p> @enderror

    @if ($attemptsLeft === 0)
        <p class="notice">You’ve had {{ \App\Http\Controllers\TrainingQuizController::ATTEMPTS_PER_DAY }} goes today. Try again tomorrow.</p>
    @else
        <form method="POST" action="{{ route('quizzes.submit', $course) }}" class="quiz">
            @csrf
            @foreach ($course->quiz_questions as $index => $question)
                <fieldset class="card quiz-question" @if ($result && in_array($index + 1, $result['wrong'], true)) aria-describedby="quiz-wrong-{{ $index }}" @endif>
                    <legend><span class="muted">{{ $index + 1 }}.</span> {{ $question['question'] }}</legend>
                    @if ($result && in_array($index + 1, $result['wrong'], true))
                        <p class="field-error" id="quiz-wrong-{{ $index }}">Not right last time.</p>
                    @endif
                    @foreach ($question['options'] as $option => $label)
                        <label class="check"><input type="radio" name="answers[{{ $index }}]" value="{{ $option }}" required> {{ $label }}</label>
                    @endforeach
                </fieldset>
            @endforeach
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Hand in</button>
                <span class="muted small">{{ $attemptsLeft }} {{ $attemptsLeft === 1 ? 'go' : 'goes' }} left today</span>
            </div>
        </form>
    @endif
@endsection
