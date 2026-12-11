@extends('layouts.app')

@section('title', $change->reference())

@section('content')
    <a href="{{ route('changes.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Change requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $change->reference() }}: {{ $change->title }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $change->status === 'pending', 'status-open' => $change->status === 'approved', 'status-closed' => $change->status === 'done', 'pill-fail' => in_array($change->status, ['rejected', 'rolled_back'], true)])>{{ $change->statusLabel() }}</span>
                {{ $change->kindLabel() }} · {{ $change->riskLabel() }} risk
                @if ($change->isWaitingToBeClosed()) <span class="due-badge is-overdue">finished: say how it went</span> @endif
                @if ($change->isLateForApproval()) <span class="due-badge is-overdue">should have started</span> @endif
            </p>
        </div>
    </div>

    @if ($clashes->isNotEmpty())
        <div class="notice notice-warning">
            <p><strong>At the same time:</strong></p>
            <ul>
                @foreach ($clashes as $clash)
                    <li><a href="{{ route('changes.show', $clash) }}">{{ $clash->reference() }}: {{ $clash->title }}</a> ({{ $clash->system }}, {{ $clash->window() }}, {{ mb_strtolower($clash->statusLabel()) }})</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php($me = auth()->user())
    @php($decides = $change->mayBeDecidedBy($me))
    @php($closes = $change->isOpen() && $change->mayBeClosedBy($me))
    <div @class(['ticket-layout' => $decides || $closes])>
        <div>
            <dl class="facts card">
                <dt>System</dt><dd>{{ $change->system }}</dd>
                <dt>When</dt><dd>{{ $change->window() }}</dd>
                <dt>What will be done</dt><dd>{!! nl2br(e($change->description)) !!}</dd>
                <dt>Why</dt><dd>{!! nl2br(e($change->reason)) !!}</dd>
                <dt>Affected</dt><dd>{!! nl2br(e($change->impact)) !!}</dd>
                <dt>How to undo it</dt><dd>{!! $change->rollback_plan ? nl2br(e($change->rollback_plan)) : '<span class="muted">Not given</span>' !!}</dd>
                <dt>Asked for</dt><dd>{{ $change->created_at->format('j M Y H:i') }}@if ($change->requestedBy) by {{ $change->requestedBy->name }}@endif</dd>
                @if ($change->kind === 'standard')
                    <dt>Approval</dt><dd>Pre-approved as a standard change</dd>
                @elseif ($change->decided_at)
                    <dt>{{ $change->status === 'rejected' ? 'Rejected' : 'Approved' }}</dt><dd>{{ $change->decided_at->format('j M Y H:i') }}@if ($change->decidedBy) by {{ $change->decidedBy->name }}@endif @if ($change->decision_note)<br>{{ $change->decision_note }}@endif</dd>
                @endif
                @if ($change->closed_at)
                    <dt>Closed</dt><dd>{{ $change->closed_at->format('j M Y H:i') }}: {{ mb_strtolower(\App\Models\ChangeRequest::STATUSES[$change->status]) }}@if ($change->outcome_note)<br>{{ $change->outcome_note }}@endif</dd>
                @endif
            </dl>
        </div>

        @if ($decides || $closes)
            <aside class="ticket-sidebar">
                @if ($decides)
                    <form method="POST" class="card">
                        @csrf
                        <h3 class="sub-title">Decide</h3>
                        <label class="field">
                            <span>Note <small class="muted">(needed to reject)</small></span>
                            <textarea name="decision_note" rows="3" maxlength="1000" @error('decision_note', 'decide') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                            @error('decision_note', 'decide') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="after-hours-buttons">
                            <button type="submit" formaction="{{ route('changes.approve', $change) }}" class="btn btn-primary btn-sm">Approve</button>
                            <button type="submit" formaction="{{ route('changes.reject', $change) }}" class="btn btn-sm">Reject</button>
                        </div>
                    </form>
                @endif

                @if ($closes && $change->status === 'approved' && ! $change->starts_at->isFuture())
                    <form method="POST" action="{{ route('changes.close', $change) }}" class="card">
                        @csrf
                        <h3 class="sub-title">How did it go?</h3>
                        <fieldset class="field">
                            <legend>Outcome</legend>
                            <label class="check"><input type="radio" name="outcome" value="done" @checked(old('outcome', 'done') === 'done')> Done</label>
                            <label class="check"><input type="radio" name="outcome" value="rolled_back" @checked(old('outcome') === 'rolled_back')> Rolled back</label>
                        </fieldset>
                        @error('outcome', 'close') <p class="field-error">{{ $message }}</p> @enderror
                        <label class="field">
                            <span>Note <small class="muted">(needed if rolled back)</small></span>
                            <textarea name="outcome_note" rows="3" maxlength="1000" @error('outcome_note', 'close') aria-invalid="true" @enderror>{{ old('outcome_note') }}</textarea>
                            @error('outcome_note', 'close') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Close it</button>
                    </form>
                @endif

                @if ($closes)
                    <details class="card action-done">
                        <summary>Cancel this change</summary>
                        <form method="POST" action="{{ route('changes.cancel', $change) }}">
                            @csrf
                            <label class="field">
                                <span>Why <small class="muted">(optional)</small></span>
                                <textarea name="outcome_note" rows="2" maxlength="1000"></textarea>
                            </label>
                            <button type="submit" class="btn btn-sm">Cancel it</button>
                        </form>
                    </details>
                @endif
            </aside>
        @endif
    </div>
@endsection
