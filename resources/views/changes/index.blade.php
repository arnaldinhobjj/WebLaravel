@extends('layouts.app')

@section('title', 'Change requests')

@php($pill = fn (\App\Models\ChangeRequest $change): array => ['pill', 'status-waiting' => $change->status === 'pending', 'status-open' => $change->status === 'approved', 'status-closed' => $change->status === 'done', 'pill-fail' => in_array($change->status, ['rejected', 'rolled_back'], true)])

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Change requests</h2>
            <p class="page-sub">Planned changes to systems. Standard changes are routine and low risk, so they go ahead without waiting; normal and emergency changes need someone else to approve them. Once a change has started, close it as done or rolled back.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $toApprove > 0])><span class="muted">To approve</span><strong>{{ $toApprove }}</strong></div>
        <div class="card stat-card"><span class="muted">In the next 7 days</span><strong>{{ $thisWeek }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $toClose > 0])><span class="muted">Finished, not closed</span><strong>{{ $toClose }}</strong></div>
        <div class="card stat-card"><span class="muted">Rolled back this year</span><strong>{{ $rolledBack }}</strong></div>
    </div>

    @php($asks = auth()->user()->can('changes.create'))
    <div @class(['ticket-layout' => $asks])>
        <div>
            <nav class="tabs" aria-label="Change requests">
                @foreach (\App\Models\ChangeRequest::TABS as $key => $label)
                    <a href="{{ route('changes.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($changes->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'pending' ? 'Nothing waiting for approval.' : 'No changes here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Change</th><th>System</th><th>When</th><th>Risk</th><th>Asked by</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($changes as $change)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('changes.show', $change) }}">{{ $change->reference() }}: {{ $change->title }}</a><div class="muted small">{{ $change->kindLabel() }}</div></td>
                                    <td>{{ $change->system }}</td>
                                    <td class="nowrap">
                                        {{ $change->window() }}
                                        @if ($change->isWaitingToBeClosed()) <div class="due-badge is-overdue">close it</div>
                                        @elseif ($change->isLateForApproval()) <div class="due-badge is-overdue">start time passed</div>
                                        @endif
                                    </td>
                                    <td><span @class(['pill', 'pill-fail' => $change->risk === 'high', 'status-waiting' => $change->risk === 'medium'])>{{ $change->riskLabel() }}</span></td>
                                    <td>{{ $change->requestedBy?->name ?? '—' }}</td>
                                    <td><span @class($pill($change))>{{ $change->statusLabel() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($asks)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('changes.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Ask for a change</h3>
                    <label class="field">
                        <span>What is changing</span>
                        <input type="text" name="title" required maxlength="150" value="{{ old('title') }}" @error('title') aria-invalid="true" @enderror>
                        @error('title') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>System</span>
                        <input type="text" name="system" required maxlength="100" value="{{ old('system') }}" placeholder="e.g. Email, Firewall, WMS" @error('system') aria-invalid="true" @enderror>
                        @error('system') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Kind</span>
                            <select name="kind" required>
                                @foreach (\App\Models\ChangeRequest::KINDS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('kind', 'normal') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Risk</span>
                            <select name="risk" required @error('risk') aria-invalid="true" @enderror>
                                @foreach (\App\Models\ChangeRequest::RISKS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('risk', 'low') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    @error('risk') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Starts</span>
                            <input type="datetime-local" name="starts_at" required value="{{ old('starts_at') }}" @error('starts_at') aria-invalid="true" @enderror>
                        </label>
                        <label class="field">
                            <span>Ends</span>
                            <input type="datetime-local" name="ends_at" required value="{{ old('ends_at') }}" @error('ends_at') aria-invalid="true" @enderror>
                        </label>
                    </div>
                    @error('starts_at') <p class="field-error">{{ $message }}</p> @enderror
                    @error('ends_at') <p class="field-error">{{ $message }}</p> @enderror
                    <label class="field">
                        <span>What will be done</span>
                        <textarea name="description" rows="3" required maxlength="3000" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Why</span>
                        <textarea name="reason" rows="2" required maxlength="1000" @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                        @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What will be affected, and for how long</span>
                        <textarea name="impact" rows="2" required maxlength="1000" @error('impact') aria-invalid="true" @enderror>{{ old('impact') }}</textarea>
                        @error('impact') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How to undo it <small class="muted">(not needed for standard changes)</small></span>
                        <textarea name="rollback_plan" rows="2" maxlength="1000" @error('rollback_plan') aria-invalid="true" @enderror>{{ old('rollback_plan') }}</textarea>
                        @error('rollback_plan') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Send</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
