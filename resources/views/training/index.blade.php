@extends('layouts.app')

@section('title', 'Training')

@php
    $link = fn (array $changes) => route('training.index', array_filter(array_merge(['department' => $department, 'problems' => $problemsOnly ? 1 : null], $changes)));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Training <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who has done which course, and whose certificates have run out or will within {{ \App\Models\TrainingRecord::EXPIRING_WITHIN_DAYS }} days.</p>
        </div>
        <div class="page-head-actions">
            @if ($expiredCount > 0)
                <a href="{{ $link(['problems' => 1]) }}" class="pill pill-fail">{{ $expiredCount }} expired</a>
            @endif
            @if ($expiringCount > 0)
                <a href="{{ $link(['problems' => 1]) }}" class="pill status-in_progress">{{ $expiringCount }} running out</a>
            @endif
            @can('training.create')
                <a href="{{ route('imports.show', 'training') }}" class="btn">Import CSV</a>
            @endcan
        </div>
    </div>

    @if ($courses->isNotEmpty())
        <form method="GET" action="{{ route('training.index') }}" class="filters" data-auto-submit>
            @if ($problemsOnly)
                <input type="hidden" name="problems" value="1">
            @endif
            <label class="field-inline">
                <span>Department</span>
                <select name="department">
                    <option value="">All</option>
                    @foreach ($departments as $choice)
                        <option value="{{ $choice->id }}" @selected($department === (string) $choice->id)>{{ $choice->name }}</option>
                    @endforeach
                </select>
            </label>
            <a href="{{ $link(['problems' => $problemsOnly ? null : 1]) }}" @class(['view-chip', 'is-active' => $problemsOnly]) @if ($problemsOnly) aria-current="page" @endif>Only expired or running out</a>
            <noscript><button type="submit" class="btn">Filter</button></noscript>
        </form>
    @endif

    @can('training.create')
        @if ($courses->isNotEmpty())
            <details class="card visitor-register" @if ($errors->hasAny(['training_course_id', 'user_ids', 'user_ids.*', 'completed_on', 'note'])) open @endif>
                <summary><x-icon name="plus" :size="16" /> Record training</summary>
                <form method="POST" action="{{ route('training.records.store') }}" class="visitor-form">
                    @csrf
                    <div class="field-row">
                        <label class="field">
                            <span>Course</span>
                            <select name="training_course_id" required>
                                @foreach ($courses as $course)
                                    <option value="{{ $course->id }}" @selected((string) old('training_course_id') === (string) $course->id)>{{ $course->name }}</option>
                                @endforeach
                            </select>
                            @error('training_course_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Completed on</span>
                            <input type="date" name="completed_on" required max="{{ today()->toDateString() }}" value="{{ old('completed_on', today()->toDateString()) }}">
                            @error('completed_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small>(optional)</small></span>
                            <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Certificate no., trainer">
                            @error('note') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <fieldset class="check-list">
                        <legend>Who completed it</legend>
                        <div class="people-picks">
                            @foreach ($everyone as $person)
                                <label class="check"><input type="checkbox" name="user_ids[]" value="{{ $person->id }}" @checked(in_array((string) $person->id, array_map('strval', old('user_ids', [])), true))> <span>{{ $person->name }}</span></label>
                            @endforeach
                        </div>
                        @error('user_ids') <p class="field-error">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Record</button>
                    </div>
                </form>
            </details>
        @endif
    @endcan

    @can('training.edit')
        <details class="card visitor-register" @if ($errors->hasAny(['name', 'valid_for_months', 'description', 'course']) || $courses->isEmpty()) open @endif>
            <summary><x-icon name="settings" :size="16" /> Courses ({{ $courses->count() }})</summary>
            <div class="visitor-form">
                @error('course') <p class="field-error">{{ $message }}</p> @enderror
                @foreach ($courses as $course)
                    <form method="POST" action="{{ route('training.courses.update', $course) }}" class="course-row">
                        @csrf
                        @method('PUT')
                        <label class="sr-only" for="course-name-{{ $course->id }}">Name</label>
                        <input id="course-name-{{ $course->id }}" type="text" name="name" maxlength="120" required value="{{ $course->name }}">
                        <label class="sr-only" for="course-months-{{ $course->id }}">Valid for (months)</label>
                        <input id="course-months-{{ $course->id }}" type="number" name="valid_for_months" min="1" max="240" value="{{ $course->valid_for_months }}" placeholder="Never expires" title="Valid for how many months (empty: never expires)">
                        <span class="muted small">months</span>
                        <button type="submit" class="btn btn-sm">Save</button>
                        <a href="{{ route('training.quiz.edit', $course) }}" class="link-btn small" title="Questions people answer to complete this course">{{ $course->hasQuiz() ? 'Quiz ('.count($course->quiz_questions).')' : 'Add a quiz' }}</a>
                        @can('training.delete')
                            <button type="submit" class="link-btn danger small" form="delete-course-{{ $course->id }}">Delete</button>
                        @endcan
                    </form>
                    @can('training.delete')
                        <form method="POST" action="{{ route('training.courses.destroy', $course) }}" id="delete-course-{{ $course->id }}" data-confirm="Delete {{ $course->name }} and everyone’s records of it?" hidden>
                            @csrf
                            @method('DELETE')
                        </form>
                    @endcan
                @endforeach
                <form method="POST" action="{{ route('training.courses.store') }}" class="course-row course-new">
                    @csrf
                    <label class="sr-only" for="new-course-name">New course</label>
                    <input id="new-course-name" type="text" name="name" maxlength="120" required placeholder="New course, e.g. Fire warden" value="{{ old('name') }}">
                    <label class="sr-only" for="new-course-months">Valid for (months)</label>
                    <input id="new-course-months" type="number" name="valid_for_months" min="1" max="240" placeholder="Never expires" value="{{ old('valid_for_months') }}" title="Valid for how many months (empty: never expires)">
                    <span class="muted small">months</span>
                    <button type="submit" class="btn btn-primary btn-sm">Add course</button>
                </form>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
                @error('valid_for_months') <p class="field-error">{{ $message }}</p> @enderror
                <p class="muted small">Changing how long a course stays valid applies to new records; ones already recorded keep their expiry date.</p>
            </div>
        </details>
    @endcan

    @if ($courses->isEmpty())
        <div class="empty-state">
            <x-icon name="list-checks" :size="28" />
            <p><strong>No courses yet.</strong></p>
        </div>
    @elseif ($people->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>{{ $problemsOnly ? 'Nobody’s training has run out or is about to.' : 'Nobody here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table rota training-matrix">
                <thead>
                    <tr>
                        <th>Person</th>
                        @foreach ($courses as $course)
                            <th>{{ $course->name }}<br><span class="muted small">{{ $course->validityLabel() }}</span></th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr>
                            <th scope="row"><a href="{{ route('directory.show', $person) }}#training">{{ $person->name }}</a><br><span class="muted small">{{ $person->department?->name }}</span></th>
                            @foreach ($courses as $course)
                                <td>@include('training._cell', ['record' => $latest["{$person->id}-{$course->id}"] ?? null])</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $people->links() }}
    @endif
@endsection
