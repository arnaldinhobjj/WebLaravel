@extends('layouts.app')

@section('title', "Edit schedule: {$schedule->template->name}")

@section('content')
    <a href="{{ route('inspections.schedule') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Inspection schedule</a>
    <h2 class="section-title">Edit schedule</h2>

    <form method="POST" action="{{ route('inspections.schedule.update', $schedule) }}" class="card narrow-form visitor-form">
        @csrf
        @method('PUT')
        @include('inspections._schedule-fields')
        <p class="muted">Leave the next due date as it is to keep the current rhythm: later dates follow on from it at the new frequency. An inspection already started keeps its due date.</p>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="{{ route('inspections.schedule') }}" class="btn">Cancel</a>
        </div>
    </form>
@endsection
