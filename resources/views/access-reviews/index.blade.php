@extends('layouts.app')

@section('title', 'Access reviews')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Access reviews</h2>
            <p class="page-sub">Who has access to each system, checked regularly. The reviewer keeps, removes or changes each account, IT makes the removals and changes, and then the review is closed. A repeating review sets up the next one when it closes.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Open</span><strong>{{ $openCount }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $overdueCount > 0])><span class="muted">Overdue</span><strong>{{ $overdueCount }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $toAction > 0])><span class="muted">Removals and changes to make</span><strong>{{ $toAction }}</strong></div>
        <div class="card stat-card"><span class="muted">Accounts removed this year</span><strong>{{ $removedThisYear }}</strong></div>
    </div>

    @php($sets = auth()->user()->can('access_reviews.create'))
    <div @class(['ticket-layout' => $sets])>
        <div>
            <nav class="tabs" aria-label="Access reviews">
                <a href="{{ route('access-reviews.index') }}" @class(['tab', 'is-active' => $tab === 'open']) @if ($tab === 'open') aria-current="page" @endif>Open</a>
                <a href="{{ route('access-reviews.index', ['tab' => 'done']) }}" @class(['tab', 'is-active' => $tab === 'done']) @if ($tab === 'done') aria-current="page" @endif>Done</a>
            </nav>

            @if ($reviews->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'No reviews waiting.' : 'No reviews done yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>System</th><th>Reviewer</th><th>Accounts</th><th>{{ $tab === 'open' ? 'Due' : 'Done' }}</th><th>Progress</th></tr></thead>
                        <tbody>
                            @foreach ($reviews as $review)
                                @php($decided = $review->entries->whereNotNull('decision')->count())
                                @php($removed = $review->entries->where('decision', 'remove')->count())
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('access-reviews.show', $review) }}">{{ $review->system }}</a>@if ($review->repeat_every_months)<div class="muted small">{{ \App\Models\AccessReview::REPEATS[$review->repeat_every_months] ?? '' }}</div>@endif</td>
                                    <td>{{ $review->reviewer?->name ?? '—' }}</td>
                                    <td>{{ $review->entries->count() }}</td>
                                    <td class="nowrap">
                                        @if ($review->isOpen())
                                            <span @class(['due-badge', 'is-overdue' => $review->isOverdue()])>{{ $review->due_on->format('j M Y') }}</span>
                                        @else
                                            {{ $review->completed_on?->format('j M Y') }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($review->isOpen())
                                            {{ $decided }} of {{ $review->entries->count() }} decided
                                            @php($toMake = $review->entries->filter->needsAction()->count())
                                            @if ($toMake > 0) <div class="muted small">{{ $toMake }} to make</div> @endif
                                        @else
                                            {{ $removed }} removed
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($sets)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('access-reviews.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Set up a review</h3>
                    <label class="field">
                        <span>System</span>
                        <input type="text" name="system" required maxlength="100" value="{{ old('system') }}" @error('system') aria-invalid="true" @enderror>
                        @error('system') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Reviewer</span>
                        <select name="reviewer_id" required @error('reviewer_id') aria-invalid="true" @enderror>
                            <option value="">Pick someone</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('reviewer_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('reviewer_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Due by</span>
                            <input type="date" name="due_on" required value="{{ old('due_on', today()->addWeeks(2)->toDateString()) }}" @error('due_on') aria-invalid="true" @enderror>
                            @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Repeat</span>
                            <select name="repeat_every_months">
                                <option value="">Just once</option>
                                @foreach (\App\Models\AccessReview::REPEATS as $months => $label)
                                    <option value="{{ $months }}" @selected((string) old('repeat_every_months', '6') === (string) $months)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Accounts <small class="muted">(one per line; add a comma and the access level if you like)</small></span>
                        <textarea name="accounts" rows="8" required placeholder="sam.okafor@fortvale.test, Admin&#10;priya.natarajan, Read only&#10;svc-backup" @error('accounts') aria-invalid="true" @enderror>{{ old('accounts') }}</textarea>
                        @error('accounts') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <p class="muted small">Accounts are matched to people by email, username or name, so you can see who has left.</p>
                    <button type="submit" class="btn btn-primary">Set it up</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
