@extends('layouts.app')

@section('title', 'DSE assessments')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">DSE assessments</h2>
            <p class="page-sub">A quick check of your screen, chair and desk once a year, or sooner if your workstation changes.</p>
        </div>
    </div>

    @if ($canReview)
        <nav class="tabs" aria-label="DSE">
            <a href="{{ route('dse.index') }}" @class(['tab', 'is-active' => ! $reviewing]) @unless ($reviewing) aria-current="page" @endunless>Mine</a>
            <a href="{{ route('dse.index', ['tab' => 'review']) }}" @class(['tab', 'is-active' => $reviewing]) @if ($reviewing) aria-current="page" @endif>
                To review @if ($awaiting->isNotEmpty()) <span class="tab-count">{{ $awaiting->count() }}</span> @endif
            </a>
        </nav>
    @endif

    @if ($reviewing)
        @if ($awaiting->isEmpty())
            <div class="empty-state"><p><strong>Nothing waiting for review.</strong></p></div>
        @endif
        @foreach ($awaiting as $assessment)
            <div class="card dse-review" id="assessment-{{ $assessment->id }}">
                <div class="handover-head">
                    <strong>{{ $assessment->user->name }}</strong>
                    <span class="muted small">{{ $assessment->completed_on->format('j M Y') }}</span>
                </div>
                <ul class="dse-issues">
                    @foreach ($assessment->issueLabels() as $issue)
                        <li>{{ $issue }}</li>
                    @endforeach
                </ul>
                @if ($assessment->comments) <p class="small">“{{ $assessment->comments }}”</p> @endif
                <form method="POST" action="{{ route('dse.review', $assessment) }}" class="action-done-form">
                    @csrf
                    <input type="text" name="review_note" maxlength="500" required placeholder="What was done, e.g. footrest ordered" aria-label="What was done">
                    <button type="submit" class="btn btn-sm btn-primary">Mark reviewed</button>
                </form>
            </div>
        @endforeach
        @error('review_note') <p class="notice notice-warning">{{ $message }}</p> @enderror

        @if ($recentlyReviewed->isNotEmpty())
            <h3 class="sub-title">Recently reviewed</h3>
            <ul class="plain-list">
                @foreach ($recentlyReviewed as $assessment)
                    <li><strong>{{ $assessment->user->name }}</strong> · {{ $assessment->review_note }} <span class="muted small">({{ $assessment->reviewedBy?->name ?? '—' }}, {{ $assessment->reviewed_at->format('j M') }})</span></li>
                @endforeach
            </ul>
        @endif
    @else
        <div class="ticket-layout">
            <div>
                @if ($latest && $latest->nextDueOn()->isFuture())
                    <div class="notice">
                        Your last assessment was on {{ $latest->completed_on->format('j F Y') }}; the next is due {{ $latest->nextDueOn()->format('j F Y') }}.
                        @if ($latest->needsReview()) Your {{ str('issue')->plural($latest->issue_count) }} {{ $latest->issue_count === 1 ? 'is' : 'are' }} waiting for review. @endif
                        You can do it again any time your workstation changes.
                    </div>
                @elseif ($latest)
                    <div class="notice notice-warning">Your assessment from {{ $latest->completed_on->format('j F Y') }} is out of date. Please do it again below.</div>
                @else
                    <div class="notice notice-warning">You haven’t done a DSE assessment yet. It takes two minutes.</div>
                @endif

                @can('dse.create')
                    <form method="POST" action="{{ route('dse.store') }}" class="card dse-form">
                        @csrf
                        <h3 class="sub-title">Your workstation</h3>
                        @error('answers') <p class="field-error">{{ $message }}</p> @enderror
                        @foreach (\App\Models\DseAssessment::QUESTIONS as $key => $question)
                            <fieldset class="dse-question">
                                <legend>{{ $question }}</legend>
                                <label class="check"><input type="radio" name="answers[{{ $key }}]" value="yes" required @checked(old("answers.$key") === 'yes')> Yes</label>
                                <label class="check"><input type="radio" name="answers[{{ $key }}]" value="no" @checked(old("answers.$key") === 'no')> No</label>
                            </fieldset>
                        @endforeach
                        <label class="field">
                            <span>Anything else? <small class="muted">(needed if you answered no)</small></span>
                            <textarea name="comments" rows="3" maxlength="1000" @error('comments') aria-invalid="true" @enderror>{{ old('comments') }}</textarea>
                            @error('comments') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Send assessment</button>
                    </form>
                @endcan
            </div>
            <aside class="ticket-sidebar">
                <div class="card">
                    <h3 class="sub-title">Your assessments</h3>
                    @if (! $latest)
                        <p class="muted">None yet.</p>
                    @else
                        <ul class="plain-list">
                            @foreach (collect([$latest])->concat($history) as $assessment)
                                <li>
                                    {{ $assessment->completed_on->format('j M Y') }} ·
                                    @if ($assessment->issue_count === 0)
                                        <span class="pill pill-pass">All fine</span>
                                    @elseif ($assessment->reviewed_at)
                                        {{ $assessment->issue_count }} {{ str('issue')->plural($assessment->issue_count) }}, reviewed
                                        <br><span class="muted small">{{ $assessment->review_note }}</span>
                                    @else
                                        <span class="pill status-waiting">{{ $assessment->issue_count }} {{ str('issue')->plural($assessment->issue_count) }} awaiting review</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </aside>
        </div>
    @endif
@endsection
