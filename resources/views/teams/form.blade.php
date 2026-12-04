@extends('layouts.app')

@section('title', $team->exists ? 'Edit '.$team->name : 'New team')

@php
    $memberIds = array_map('strval', old('member_ids', $team->exists ? $team->members->pluck('id')->all() : []));
    $courseIds = array_map('strval', old('course_ids', $team->exists ? $team->requiredCourses->pluck('id')->all() : []));
@endphp

@section('content')
    <a href="{{ $team->exists ? route('teams.show', $team) : route('teams.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $team->exists ? $team->name : 'Teams' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $team->exists ? ($canEditAll ? 'Edit team' : 'Change members') : 'New team' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $team->exists ? route('teams.update', $team) : route('teams.store') }}" class="narrow-form">
        @csrf
        @if ($team->exists) @method('PUT') @endif
        <div class="card">
            @if ($canEditAll)
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name', $team->name) }}" placeholder="e.g. First aiders" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Lead</span>
                        <select name="lead_id">
                            <option value="">Nobody</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('lead_id', $team->lead_id) === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('lead_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
                <label class="field">
                    <span>What the team does <small>(optional)</small></span>
                    <input type="text" name="description" maxlength="255" value="{{ old('description', $team->description) }}">
                    @error('description') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endif
            <fieldset class="check-list">
                <legend>Members <small class="muted">(the lead is always a member)</small></legend>
                <div class="people-picks">
                    @foreach ($people as $person)
                        <label class="check"><input type="checkbox" name="member_ids[]" value="{{ $person->id }}" @checked(in_array((string) $person->id, $memberIds, true))> <span>{{ $person->name }} <small class="muted">{{ $person->department?->name }}</small></span></label>
                    @endforeach
                </div>
                @error('member_ids') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            @if ($canEditAll)
                <fieldset class="check-list">
                    <legend>Training every member needs</legend>
                    @if ($courses->isEmpty())
                        <p class="muted small">No courses yet. Add them on the Training page.</p>
                    @else
                        <div class="people-picks">
                            @foreach ($courses as $course)
                                <label class="check"><input type="checkbox" name="course_ids[]" value="{{ $course->id }}" @checked(in_array((string) $course->id, $courseIds, true))> <span>{{ $course->name }}</span></label>
                            @endforeach
                        </div>
                    @endif
                    @error('course_ids') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
            @endif
        </div>
        <div class="form-actions">
            <a href="{{ $team->exists ? route('teams.show', $team) : route('teams.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $team->exists ? 'Save' : 'Create team' }}</button>
        </div>
    </form>
@endsection
