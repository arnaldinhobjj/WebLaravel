@extends('layouts.app')

@section('title', 'Training request: '.$trainingRequest->name())

@section('content')
    <a href="{{ route('training-requests.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Training requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $trainingRequest->name() }}</h2>
            <p class="page-sub">{{ $trainingRequest->user->name }} · @include('training-requests._status')</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <dl class="facts card">
                <div><dt>Requested</dt><dd>{{ $trainingRequest->created_at->format('j M Y') }}</dd></div>
                <div><dt>Manager</dt><dd>{{ $trainingRequest->user->manager?->name ?? 'Nobody set (training administrators decide)' }}</dd></div>
                @if ($trainingRequest->provider) <div><dt>Provider</dt><dd>{{ $trainingRequest->provider }}</dd></div> @endif
                <div><dt>Cost</dt><dd>{{ $trainingRequest->cost !== null ? '£'.number_format((float) $trainingRequest->cost, 2) : 'Not given' }}</dd></div>
                @if ($trainingRequest->wanted_by) <div><dt>Needed by</dt><dd>{{ $trainingRequest->wanted_by->format('j M Y') }}</dd></div> @endif
                @if ($trainingRequest->decidedBy) <div><dt>{{ $trainingRequest->status === 'declined' ? 'Declined by' : 'Approved by' }}</dt><dd>{{ $trainingRequest->decidedBy->name }}, {{ $trainingRequest->decided_at->format('j M Y') }}</dd></div> @endif
                @if ($trainingRequest->decision_note) <div><dt>Why</dt><dd>{{ $trainingRequest->decision_note }}</dd></div> @endif
                @if ($trainingRequest->bookedBy) <div><dt>Booked by</dt><dd>{{ $trainingRequest->bookedBy->name }}</dd></div> @endif
            </dl>

            <h3 class="sub-title">How it helps in their job</h3>
            <div class="card prose">{!! nl2br(e($trainingRequest->reason)) !!}</div>
        </div>
        <aside class="ticket-sidebar">
            @if ($mayDecide)
                <form method="POST" action="{{ route('training-requests.decide', $trainingRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Decide</h3>
                    <fieldset class="field">
                        <legend>Decision</legend>
                        <label class="check"><input type="radio" name="decision" value="approved" @checked(old('decision', 'approved') === 'approved')> Approve</label>
                        <label class="check"><input type="radio" name="decision" value="declined" @checked(old('decision') === 'declined')> Decline</label>
                    </fieldset>
                    <label class="field">
                        <span>Note <small class="muted">(needed when declining)</small></span>
                        <textarea name="decision_note" rows="2" maxlength="500" @error('decision_note', 'decision') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                        @error('decision_note', 'decision') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Save decision</button>
                </form>
            @endif

            @if ($managesAll && $trainingRequest->status === 'approved')
                <form method="POST" action="{{ route('training-requests.book', $trainingRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Book it</h3>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="booked_on" required value="{{ old('booked_on', $trainingRequest->wanted_by?->toDateString()) }}" @error('booked_on', 'booking') aria-invalid="true" @enderror>
                        @error('booked_on', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Provider</span>
                        <input type="text" name="provider" maxlength="120" value="{{ old('provider', $trainingRequest->provider) }}">
                    </label>
                    <label class="field">
                        <span>Cost in £</span>
                        <input type="number" name="cost" min="0" step="0.01" value="{{ old('cost', $trainingRequest->cost) }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Save booking</button>
                </form>
            @endif

            @if ($managesAll && $trainingRequest->status === 'booked')
                <form method="POST" action="{{ route('training-requests.complete', $trainingRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Attended?</h3>
                    @error('booked_on', 'booking') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="muted small">{{ $trainingRequest->course ? 'Adds '.$trainingRequest->course->name.' on '.$trainingRequest->booked_on->format('j M Y').' to their training record.' : 'Marks the request as attended.' }}</p>
                    <button type="submit" class="btn btn-primary">Mark attended</button>
                </form>
            @endif

            @if (($isMine || $managesAll) && in_array($trainingRequest->status, ['pending', 'approved', 'booked'], true))
                <form method="POST" action="{{ route('training-requests.cancel', $trainingRequest) }}" class="inline-form" data-confirm="Cancel this training request?">
                    @csrf
                    <button type="submit" class="link-btn">Cancel request</button>
                </form>
            @endif
        </aside>
    </div>
@endsection
