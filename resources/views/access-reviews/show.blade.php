@extends('layouts.app')

@section('title', 'Access review: '.$review->system)

@section('content')
    @php($me = auth()->user())
    @if ($me->can('access_reviews.view'))
        <a href="{{ route('access-reviews.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Access reviews</a>
    @endif

    <div class="page-head">
        <div>
            <h2 class="section-title">Who has access to {{ $review->system }}</h2>
            <p class="page-sub">
                @if ($review->isOpen())
                    <span @class(['due-badge', 'is-overdue' => $review->isOverdue()])>due by {{ $review->due_on->format('D j M Y') }}</span>
                @else
                    <span class="pill status-closed">Done {{ $review->completed_on?->format('j M Y') }}</span>
                @endif
                Reviewer: {{ $review->reviewer?->name ?? 'nobody' }}
                @if ($review->repeat_every_months) · {{ \App\Models\AccessReview::REPEATS[$review->repeat_every_months] ?? '' }} @endif
            </p>
        </div>
    </div>

    @if ($review->summary)
        <p class="card">{{ $review->summary }}</p>
    @endif

    @php($decides = $review->mayBeDecidedBy($me))
    @php($actions = $review->isOpen() && $me->can('access_reviews.edit'))
    @error('decisions', 'decide') <p class="field-error">{{ $message }}</p> @enderror

    <form method="POST" action="{{ route('access-reviews.decide', $review) }}" id="decide-form">
        @csrf
    </form>

    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Account</th><th>Person</th><th>Access</th><th>Decision</th><th>Note</th>@if ($actions)<th></th>@endif</tr></thead>
            <tbody>
                @foreach ($review->entries as $entry)
                    @php($leftOn = $entry->user_id ? ($leavers[$entry->user_id] ?? null) : null)
                    @php($locked = ! $decides || $entry->actioned_at !== null)
                    <tr>
                        <td>{{ $entry->account }}</td>
                        <td>
                            @if ($entry->user)
                                {{ $entry->user->name }}
                                @if ($leftOn && $leftOn <= today()->toDateString()) <div class="due-badge is-overdue">left {{ \Illuminate\Support\Carbon::parse($leftOn)->format('j M Y') }}</div>
                                @elseif ($leftOn) <div class="muted small">leaving {{ \Illuminate\Support\Carbon::parse($leftOn)->format('j M') }}</div>
                                @endif
                            @else
                                <span class="muted">No match</span>
                            @endif
                        </td>
                        <td>
                            {{ $entry->access ?? '—' }}
                            @if ($entry->access_after) <div class="muted small">now {{ $entry->access_after }}</div> @endif
                        </td>
                        <td class="nowrap">
                            @if ($locked)
                                {{ \App\Models\AccessReviewEntry::DECISIONS[$entry->decision] ?? '—' }}
                                @if ($entry->actioned_at) <div class="muted small">done {{ $entry->actioned_at->format('j M') }}@if ($entry->actionedBy) by {{ $entry->actionedBy->name }}@endif</div> @endif
                            @else
                                @foreach (\App\Models\AccessReviewEntry::DECISIONS as $key => $label)
                                    <label class="check"><input type="radio" form="decide-form" name="decisions[{{ $entry->id }}]" value="{{ $key }}" @checked(old('decisions.'.$entry->id, $entry->decision) === $key)> {{ $label }}</label>
                                @endforeach
                            @endif
                        </td>
                        <td>
                            @if ($locked)
                                {{ $entry->note }}
                            @else
                                <input type="text" form="decide-form" name="notes[{{ $entry->id }}]" maxlength="300" value="{{ old('notes.'.$entry->id, $entry->note) }}" aria-label="Note for {{ $entry->account }}" placeholder="Needed for a change">
                            @endif
                        </td>
                        @if ($actions)
                            <td>
                                @if ($entry->needsAction())
                                    <form method="POST" action="{{ route('access-reviews.action', [$review, $entry]) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="{{ $entry->decision }}">
                                        <input type="hidden" name="decided_at" value="{{ $entry->decided_at?->format('Y-m-d H:i:s') }}">
                                        <input type="hidden" name="entry" value="{{ $entry->id }}">
                                        @if ($entry->decision === 'change')
                                            @php($thisRow = (int) old('entry') === $entry->id)
                                            <input type="text" name="access_after" maxlength="100" required value="{{ $thisRow ? old('access_after') : '' }}" aria-label="Access {{ $entry->account }} has now" placeholder="Access it has now" @if ($thisRow && $errors->action->has('access_after')) aria-invalid="true" @endif>
                                            @if ($thisRow) @error('access_after', 'action') <p class="field-error">{{ $message }}</p> @enderror @endif
                                        @endif
                                        <button type="submit" class="btn btn-sm">{{ $entry->decision === 'remove' ? 'Removed' : 'Changed' }}</button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($decides)
        <p><button type="submit" form="decide-form" class="btn btn-primary">Save decisions</button></p>

        <form method="POST" action="{{ route('access-reviews.complete', $review) }}" class="card narrow-form">
            @csrf
            <h3 class="sub-title">Close the review</h3>
            @php($still = $review->stillToDo())
            @if ($still)
                <p class="muted">Still to do: {{ implode(' ', $still) }}</p>
            @endif
            <label class="field">
                <span>Summary <small class="muted">(optional)</small></span>
                <textarea name="summary" rows="2" maxlength="1000" @error('summary', 'complete') aria-invalid="true" @enderror>{{ old('summary') }}</textarea>
                @error('summary', 'complete') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-sm">Close it</button>
        </form>
    @endif
@endsection
