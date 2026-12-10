@extends('layouts.app')

@section('title', 'Probation: '.$probation->user->name)

@section('content')
    <a href="{{ route('probation.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Probation</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Probation: {{ $probation->user->name }}</h2>
            <p class="page-sub">@include('probation._status')</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <dl class="facts card">
                <div><dt>Manager</dt><dd>{{ $probation->user->manager?->name ?? 'Nobody set' }}</dd></div>
                <div><dt>Started</dt><dd>{{ $probation->starts_on->format('j M Y') }}</dd></div>
                <div><dt>Midpoint review</dt><dd>{{ $probation->hasMidpointReview() ? 'Done' : 'Due '.$probation->midpoint_on->format('j M Y') }}</dd></div>
                <div><dt>{{ $probation->outcome === null ? 'Ends' : 'Finished' }}</dt><dd>{{ ($probation->closed_on ?? $probation->ends_on)->format('j M Y') }}</dd></div>
            </dl>

            <h3 class="sub-title">Reviews</h3>
            @forelse ($probation->reviews as $review)
                <article class="card">
                    <p><strong>{{ \App\Models\ProbationReview::STAGES[$review->stage] ?? $review->stage }}</strong> · {{ $review->held_on->format('j M Y') }} ·
                        <span @class(['pill', 'pill-pass' => in_array($review->outcome, ['on_track', 'passed'], true), 'pill-fail' => in_array($review->outcome, ['concerns', 'failed'], true)])>{{ $review->outcomeLabel() }}</span>
                        @if ($review->extended_to) to {{ $review->extended_to->format('j M Y') }} @endif
                    </p>
                    <div class="prose">{!! nl2br(e($review->notes)) !!}</div>
                    <p class="muted small">{{ $review->reviewer?->name }}</p>
                </article>
            @empty
                <p class="muted">No reviews yet.</p>
            @endforelse
        </div>
        @if ($mayReview)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('probation.reviews.store', $probation) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a review</h3>
                    @error('stage', 'review') <p class="field-error">{{ $message }}</p> @enderror
                    <label class="field">
                        <span>Review</span>
                        <select name="stage">
                            @foreach (\App\Models\ProbationReview::STAGES as $value => $label)
                                <option value="{{ $value }}" @selected(old('stage', $probation->hasMidpointReview() ? 'final' : 'midpoint') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Held on</span>
                        <input type="date" name="held_on" required min="{{ $probation->starts_on->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('held_on', today()->toDateString()) }}" @error('held_on', 'review') aria-invalid="true" @enderror>
                        @error('held_on', 'review') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Outcome</span>
                        <select name="outcome" @error('outcome', 'review') aria-invalid="true" @enderror>
                            @foreach (\App\Models\ProbationReview::OUTCOMES as $stage => $outcomes)
                                <optgroup label="{{ \App\Models\ProbationReview::STAGES[$stage] }}">
                                    @foreach ($outcomes as $value => $label)
                                        <option value="{{ $value }}" @selected(old('outcome') === $value)>{{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        @error('outcome', 'review') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>New end date <small class="muted">(only when extending)</small></span>
                        <input type="date" name="extended_to" value="{{ old('extended_to') }}" @error('extended_to', 'review') aria-invalid="true" @enderror>
                        @error('extended_to', 'review') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Notes</span>
                        <textarea name="notes" rows="5" maxlength="2000" required @error('notes', 'review') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                        @error('notes', 'review') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Save review</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
