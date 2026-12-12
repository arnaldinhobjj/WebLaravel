@extends('layouts.app')

@section('title', 'Training requests')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Training requests</h2>
            <p class="page-sub">Ask to go on a course. Your manager decides, then a training administrator books it.</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Training requests">
        @foreach (\App\Http\Controllers\TrainingRequestController::TABS as $key => $label)
            @if ($key === 'mine' || ($key === 'team' && $hasReports) || ($key === 'all' && $managesAll))
                <a href="{{ route('training-requests.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endif
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            @if ($requests->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'mine' ? 'You haven’t asked for any training yet.' : 'No requests here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr>@if ($tab !== 'mine')<th>Person</th>@endif<th>Training</th><th>Cost</th><th>Wanted by</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($requests as $trainingRequest)
                                <tr>
                                    @if ($tab !== 'mine')<td>{{ $trainingRequest->user->name }}</td>@endif
                                    <td><a href="{{ route('training-requests.show', $trainingRequest) }}">{{ $trainingRequest->name() }}</a></td>
                                    <td class="nowrap">{{ $trainingRequest->cost !== null ? '£'.number_format((float) $trainingRequest->cost, 2) : '—' }}</td>
                                    <td class="nowrap">{{ $trainingRequest->wanted_by?->format('j M Y') ?? '—' }}</td>
                                    <td class="nowrap">@include('training-requests._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('training_requests.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('training-requests.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Ask for training</h3>
                    <label class="field">
                        <span>Course</span>
                        <select name="training_course_id" class="select-long">
                            <option value="">Something else (describe it below)</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course->id }}" @selected((int) old('training_course_id') === $course->id)>{{ $course->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Or what it is</span>
                        <input type="text" name="title" maxlength="150" value="{{ old('title') }}" placeholder="e.g. NEBOSH General Certificate" @error('title', 'request') aria-invalid="true" @enderror>
                        @error('title', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Provider <small class="muted">(optional)</small></span>
                        <input type="text" name="provider" maxlength="120" value="{{ old('provider') }}">
                    </label>
                    <label class="field">
                        <span>Cost in £ <small class="muted">(optional)</small></span>
                        <input type="number" name="cost" min="0" step="0.01" value="{{ old('cost') }}" @error('cost', 'request') aria-invalid="true" @enderror>
                        @error('cost', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Needed by <small class="muted">(optional)</small></span>
                        <input type="date" name="wanted_by" min="{{ today()->toDateString() }}" value="{{ old('wanted_by') }}" @error('wanted_by', 'request') aria-invalid="true" @enderror>
                        @error('wanted_by', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How it helps in your job</span>
                        <textarea name="reason" rows="4" maxlength="2000" required @error('reason', 'request') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                        @error('reason', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Send request</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
