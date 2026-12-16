@extends('layouts.app')

@section('title', "{$course->name} quiz")

@section('content')
    <a href="{{ route('training.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Training</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $course->name }} quiz</h2>
            <p class="page-sub">People who pass are recorded as having done {{ $course->name }} that day. Each person gets {{ \App\Http\Controllers\TrainingQuizController::ATTEMPTS_PER_DAY }} goes a day.</p>
        </div>
        @if ($course->hasQuiz())
            <div class="page-head-actions"><a href="{{ route('quizzes.show', $course) }}" class="btn">Try it</a></div>
        @endif
    </div>

    <form method="POST" action="{{ route('training.quiz.update', $course) }}" class="card narrow-form">
        @csrf
        @method('PUT')
        <label class="field">
            <span>Questions</span>
            <textarea name="questions" rows="18" class="mono" placeholder="Where is the nearest fire exit?&#10;* Through the canteen&#10;- Down the lift&#10;- Out of the window&#10;&#10;Who do you tell about a near miss?&#10;- Nobody&#10;* Your supervisor" @error('questions') aria-invalid="true" @enderror>{{ old('questions', $text) }}</textarea>
            @error('questions')
                @foreach ($errors->get('questions') as $message)
                    <p class="field-error">{{ $message }}</p>
                @endforeach
            @enderror
            <span class="muted small">The question on its own line, then its answers: <code>*</code> for the right one, <code>-</code> for wrong ones. A blank line between questions. Empty: no quiz.</span>
        </label>
        <label class="field">
            <span>Pass mark</span>
            <span class="field-inline"><input type="number" name="pass_mark" min="1" max="100" required value="{{ old('pass_mark', $course->quiz_pass_mark ?? 80) }}"> %</span>
            @error('pass_mark') <p class="field-error">{{ $message }}</p> @enderror
        </label>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Save quiz</button></div>
    </form>

    @if ($attempts->isNotEmpty())
        <h3 class="sub-title">Latest goes</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>When</th><th class="num">Score</th><th>Result</th></tr></thead>
                <tbody>
                    @foreach ($attempts as $attempt)
                        <tr>
                            <td>{{ $attempt->user?->name ?? '—' }}</td>
                            <td>{{ $attempt->created_at->format('j M Y, H:i') }}</td>
                            <td class="num">{{ $attempt->score }}%</td>
                            <td><span @class(['pill', 'status-resolved' => $attempt->passed, 'status-closed' => ! $attempt->passed])>{{ $attempt->passed ? 'Passed' : 'Not passed' }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
