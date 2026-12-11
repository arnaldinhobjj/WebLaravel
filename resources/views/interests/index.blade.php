@extends('layouts.app')

@section('title', 'Declarations of interest')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Declarations of interest</h2>
            <p class="page-sub">Declare anything outside your job that could clash with it: shares in a supplier, a directorship, a second job, a relative who works for a customer. A manager reviews each one, and everyone confirms once a year that what they’ve declared is up to date.</p>
        </div>
    </div>

    @php($inDate = $lastConfirmation?->isInDate() ?? false)
    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $manages && $toReview > 0])>
            <span class="muted">{{ $manages ? 'To review' : 'Yours to review' }}</span>
            <strong>{{ $toReview }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">{{ $manages ? 'Current declarations' : 'Your current declarations' }}</span>
            <strong>{{ $currentCount }}</strong>
        </div>
        @if ($manages)
            <div @class(['card', 'stat-card', 'is-bad' => $unconfirmed->isNotEmpty()])>
                <span class="muted">Not confirmed in the last year</span>
                <strong>{{ $unconfirmed->count() }}</strong>
            </div>
        @endif
        <div @class(['card', 'stat-card', 'is-bad' => ! $inDate])>
            <span class="muted">You last confirmed</span>
            <strong>{{ $lastConfirmation?->confirmed_on->format('j M Y') ?? 'Never' }}</strong>
        </div>
    </div>

    @php($declares = auth()->user()->can('interests.create'))
    <div @class(['ticket-layout' => $declares])>
        <div>
            @if (count($tabs) > 1)
                <nav class="tabs" aria-label="Declarations">
                    @foreach ($tabs as $key => $label)
                        <a href="{{ route('interests.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($tab === 'unconfirmed')
                @if ($unconfirmed->isEmpty())
                    <div class="empty-state"><p><strong>Everyone has confirmed in the last year.</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Person</th><th>Last confirmed</th></tr></thead>
                            <tbody>
                                @foreach ($unconfirmed as $row)
                                    <tr>
                                        <td>{{ $row['user']->name }}@if ($row['user']->job_title)<div class="muted small">{{ $row['user']->job_title }}</div>@endif</td>
                                        <td>@if ($row['last']){{ \Illuminate\Support\Carbon::parse($row['last'])->format('j M Y') }}@else<span class="due-badge is-overdue">never</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @elseif ($declarations->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'review' ? 'Nothing to review.' : 'No declarations here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Who</th><th>Interest</th><th>When</th><th>Review</th></tr></thead>
                        <tbody>
                            @foreach ($declarations as $declaration)
                                <tr>
                                    <td>{{ $declaration->user?->name ?? '—' }}<div class="muted small">Declared {{ $declaration->created_at->format('j M Y') }}</div></td>
                                    <td class="wide-cell">
                                        <strong>{{ $declaration->party }}</strong>@if ($declaration->supplier) · @can('suppliers.view')<a href="{{ route('suppliers.show', $declaration->supplier) }}">{{ $declaration->supplier->name }}</a>@else{{ $declaration->supplier->name }}@endcan @endif
                                        <div class="muted small">{{ $declaration->kindLabel() }}</div>
                                        <div>{!! nl2br(e($declaration->details)) !!}</div>
                                    </td>
                                    <td class="nowrap">
                                        {{ $declaration->started_on ? 'Since '.$declaration->started_on->format('j M Y') : 'Ongoing' }}
                                        @if ($declaration->ended_on) <div><span @class(['pill', 'status-closed' => ! $declaration->isCurrent()])>{{ $declaration->isCurrent() ? 'Ends' : 'Ended' }} {{ $declaration->ended_on->format('j M Y') }}</span></div> @endif
                                        @if ($declaration->canBeEndedBy(auth()->user()))
                                            @php($bag = 'end'.$declaration->id)
                                            <details class="action-done" @if ($errors->getBag($bag)->any()) open @endif>
                                                <summary class="link-btn small">It’s ended</summary>
                                                <form method="POST" action="{{ route('interests.end', $declaration) }}" class="action-done-form rtw-form">
                                                    @csrf
                                                    <label class="field">
                                                        <span>Ended on</span>
                                                        <input type="date" name="ended_on" required max="{{ today()->toDateString() }}" value="{{ old('ended_on', today()->toDateString()) }}">
                                                        @error('ended_on', $bag) <p class="field-error">{{ $message }}</p> @enderror
                                                    </label>
                                                    <button type="submit" class="btn btn-sm">Save</button>
                                                </form>
                                            </details>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($declaration->isReviewed())
                                            <span class="pill pill-pass">Reviewed</span>
                                            <div class="small">{{ $declaration->review_note }}</div>
                                            <div class="muted small">{{ $declaration->reviewedBy?->name }}, {{ $declaration->reviewed_at->format('j M Y') }}</div>
                                        @else
                                            <span class="pill status-waiting">To review</span>
                                            @if ($declaration->canBeReviewedBy(auth()->user()))
                                                @php($bag = 'review'.$declaration->id)
                                                <details class="action-done" @if ($errors->getBag($bag)->any()) open @endif>
                                                    <summary class="link-btn small">Review</summary>
                                                    <form method="POST" action="{{ route('interests.review', $declaration) }}" class="action-done-form rtw-form">
                                                        @csrf
                                                        <label class="field">
                                                            <span>What’s in place</span>
                                                            <textarea name="review_note" rows="2" required maxlength="500" placeholder="e.g. Kept out of decisions on their orders">{{ old('review_note') }}</textarea>
                                                            @error('review_note', $bag) <p class="field-error">{{ $message }}</p> @enderror
                                                        </label>
                                                        <button type="submit" class="btn btn-sm">Save review</button>
                                                    </form>
                                                </details>
                                            @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $declarations->links() }}
            @endif
        </div>

        @if ($declares)
            <aside class="ticket-sidebar">
                <div class="card">
                    <h3 class="sub-title">Once a year</h3>
                    <p class="small">{{ $inDate ? 'You confirmed on '.$lastConfirmation->confirmed_on->format('j M Y').'. Confirm again any time something changes.' : 'Please confirm that what you’ve declared is up to date.' }}</p>
                    @error('confirm', 'confirm') <p class="field-error">{{ $message }}</p> @enderror
                    <form method="POST" action="{{ route('interests.confirm') }}" class="form-actions">
                        @csrf
                        @if ($iHaveCurrent)
                            <button type="submit" class="btn btn-sm">My declarations are up to date</button>
                        @else
                            <button type="submit" name="nothing_to_declare" value="1" class="btn btn-sm">I have nothing to declare</button>
                        @endif
                    </form>
                </div>
                <form method="POST" action="{{ route('interests.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Declare an interest</h3>
                    <label class="field">
                        <span>What kind</span>
                        <select name="kind" required>
                            @foreach (\App\Models\InterestDeclaration::KINDS as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>With whom</span>
                        <input type="text" name="party" required maxlength="150" placeholder="Company, organisation or person" value="{{ old('party') }}" @error('party') aria-invalid="true" @enderror>
                        @error('party') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @if ($suppliers->isNotEmpty())
                        <label class="field">
                            <span>Supplier <small class="muted">(if they are one)</small></span>
                            <select name="supplier_id" @error('supplier_id') aria-invalid="true" @enderror>
                                <option value="">—</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    @endif
                    <label class="field">
                        <span>Details</span>
                        <textarea name="details" rows="3" required maxlength="1000" placeholder="What it is and how it could touch your work" @error('details') aria-invalid="true" @enderror>{{ old('details') }}</textarea>
                        @error('details') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Since <small class="muted">(optional)</small></span>
                        <input type="date" name="started_on" max="{{ today()->toDateString() }}" value="{{ old('started_on') }}" @error('started_on') aria-invalid="true" @enderror>
                        @error('started_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Declare it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
