@extends('layouts.app')

@section('title', 'Quizzes')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Quizzes <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Pass a course’s quiz and it’s recorded as done on your training record.</p>
        </div>
    </div>

    @if ($courses->isEmpty())
        <div class="empty-state"><p><strong>No quizzes yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Course</th><th class="num">Questions</th><th class="num">Pass mark</th><th>Your training</th><th><span class="sr-only">Take</span></th></tr></thead>
                <tbody>
                    @foreach ($courses as $course)
                        @php $record = $latest->get($course->id); @endphp
                        <tr>
                            <td><strong>{{ $course->name }}</strong><br><span class="muted small">{{ $course->validityLabel() }}</span></td>
                            <td class="num">{{ count($course->quiz_questions) }}</td>
                            <td class="num">{{ $course->quiz_pass_mark }}%</td>
                            <td>@include('training._cell', ['record' => $record])</td>
                            <td><a href="{{ route('quizzes.show', $course) }}" @class(['btn', 'btn-sm', 'btn-primary' => ! $record || $record->state() !== 'valid'])>{{ $record && $record->state() === 'valid' ? 'Take again' : 'Take the quiz' }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
