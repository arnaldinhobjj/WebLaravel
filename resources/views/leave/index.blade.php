@extends('layouts.app')

@section('title', 'Leave')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Leave <x-icon name="calendar" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                Annual leave in {{ today()->year }}: <strong>{{ $annualTaken }} of {{ \App\Models\LeaveRequest::ANNUAL_ALLOWANCE }} days</strong> asked for or approved.
                @if ($approves && $counts['approve'] > 0) <strong class="text-danger">{{ $counts['approve'] }} waiting for your decision.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            @if ($approves)
                <a href="{{ route('leave.balances') }}" class="btn">Balances</a>
            @endif
            <a href="{{ route('leave.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Ask for leave</a>
        </div>
    </div>

    <nav class="tabs" aria-label="Leave">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('leave.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($requests->isEmpty())
        <div class="empty-state">
            <x-icon name="calendar" :size="28" />
            <p><strong>{{ match ($tab) { 'approve' => 'Nothing is waiting for your decision.', 'away' => 'Nobody has leave booked.', 'mine' => 'You haven’t asked for leave yet.', default => 'No leave yet.' } }}</strong></p>
        </div>
    @elseif ($tab === 'approve')
        @foreach ($requests as $leave)
            <div class="card leave-decision" id="leave-{{ $leave->id }}">
                <div class="leave-decision-head">
                    <div>
                        <strong>{{ $leave->user->name }}</strong> · {{ $leave->typeLabel() }} · {{ $leave->period() }} · {{ $leave->days }} {{ str('day')->plural($leave->days) }}
                        @if ($leave->type === 'annual')
                            <br><span class="muted small">{{ \App\Models\LeaveRequest::annualDaysTaken($leave->user, $leave->starts_on->year) }} of {{ \App\Models\LeaveRequest::ANNUAL_ALLOWANCE }} days in {{ $leave->starts_on->year }} with this one.</span>
                        @endif
                        @if ($leave->reason) <p class="muted">“{{ $leave->reason }}”</p> @endif
                    </div>
                    <span class="muted small">Asked {{ $leave->created_at->diffForHumans() }}</span>
                </div>
                @if ($clashes[$leave->id]->isNotEmpty())
                    <p class="notice notice-warning">
                        {{ $clashes[$leave->id]->count() }} {{ str('shift')->plural($clashes[$leave->id]->count()) }} to cover: {{ $clashes[$leave->id]->map(fn ($shift) => $shift->starts_at->format('D j M').' '.$shift->timeRange())->implode(', ') }}
                    </p>
                @endif
                <form method="POST" action="{{ route('leave.decide', $leave) }}" class="leave-decision-form">
                    @csrf
                    <input type="text" name="decision_note" maxlength="200" placeholder="Note (needed to decline)" aria-label="Note for {{ $leave->user->name }}">
                    <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                    <button type="submit" name="decision" value="decline" class="btn">Decline</button>
                </form>
            </div>
        @endforeach
        @error('decision_note') <p class="field-error">{{ $message }}</p> @enderror
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr>@if ($tab !== 'mine')<th>Who</th>@endif<th>When</th>@if ($tab !== 'away')<th>Type</th>@endif<th class="num">Days</th>@if ($tab !== 'away')<th>Status</th><th></th>@endif</tr></thead>
                <tbody>
                    @foreach ($requests as $leave)
                        <tr>
                            @if ($tab !== 'mine')<td>{{ $leave->user->name }}</td>@endif
                            <td class="nowrap">{{ $leave->period() }}</td>
                            @if ($tab !== 'away')<td>{{ $leave->typeLabel() }}</td>@endif
                            <td class="num">{{ $leave->days }}</td>
                            @if ($tab !== 'away')
                                <td>
                                    @include('leave._status')
                                    @if ($leave->decision_note) <br><span class="muted small">{{ $leave->decider?->name ?? 'Someone' }}: {{ $leave->decision_note }}</span> @endif
                                </td>
                                <td class="num">
                                    @if ($leave->canBeCancelledBy($me))
                                        <form method="POST" action="{{ route('leave.cancel', $leave) }}" data-confirm="Cancel your leave for {{ $leave->period() }}?">
                                            @csrf
                                            <button type="submit" class="link-btn danger">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{ $requests->links() }}
@endsection
