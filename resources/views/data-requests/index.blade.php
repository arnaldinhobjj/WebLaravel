@extends('layouts.app')

@section('title', 'Data requests')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Data requests</h2>
            <p class="page-sub">Requests from people about the data we hold on them: a copy, a correction, erasure and so on. Each has to be answered within a month of arriving, or of their proof of identity when you asked for it. A complex one can be extended once, by two more months.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Open</span><strong>{{ $openCount }}</strong></div>
        <div class="card stat-card"><span class="muted">Due within a week</span><strong>{{ $dueSoon }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $overdueCount > 0])><span class="muted">Overdue</span><strong>{{ $overdueCount }}</strong></div>
        <div class="card stat-card"><span class="muted">Waiting for ID</span><strong>{{ $waitingForId }}</strong></div>
    </div>

    @php($logs = auth()->user()->can('data_requests.create'))
    <div @class(['ticket-layout' => $logs])>
        <div>
            <nav class="tabs" aria-label="Data requests">
                @foreach (\App\Models\DataRequest::TABS as $key => $label)
                    <a href="{{ route('data-requests.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($requests->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'overdue' ? 'Nothing overdue.' : 'No requests here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Request</th><th>From</th><th>Received</th><th>{{ $tab === 'closed' ? 'Closed' : 'Due' }}</th><th>With</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($requests as $dataRequest)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('data-requests.show', $dataRequest) }}">{{ $dataRequest->reference() }}</a><div class="muted small">{{ $dataRequest->kindLabel() }}</div></td>
                                    <td>{{ $dataRequest->requester_name }}@if ($dataRequest->user) <div class="muted small">Staff: {{ $dataRequest->user->name }}</div>@endif</td>
                                    <td class="nowrap">{{ $dataRequest->received_on->format('j M Y') }}</td>
                                    <td class="nowrap">
                                        @if ($tab === 'closed')
                                            {{ $dataRequest->closed_on?->format('j M Y') ?? '—' }}
                                        @elseif ($dataRequest->dueOn())
                                            <span @class(['due-badge', 'is-overdue' => $dataRequest->isOverdue()])>{{ $dataRequest->dueOn()->format('j M Y') }}</span>
                                            @if ($dataRequest->isExtended()) <div class="muted small">extended</div> @endif
                                        @else
                                            <span class="muted">clock stopped</span>
                                        @endif
                                    </td>
                                    <td>{{ $dataRequest->assignedTo?->name ?? '—' }}</td>
                                    <td><span @class(['pill', 'status-waiting' => $dataRequest->isOpen(), 'pill-pass' => $dataRequest->status === 'done', 'pill-fail' => $dataRequest->status === 'refused', 'status-closed' => $dataRequest->status === 'withdrawn'])>{{ $dataRequest->statusLabel() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($logs)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('data-requests.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a request</h3>
                    <label class="field">
                        <span>What they asked for</span>
                        <select name="kind" required>
                            @foreach (\App\Models\DataRequest::KINDS as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind', 'access') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>From</span>
                        <input type="text" name="requester_name" required maxlength="150" value="{{ old('requester_name') }}" @error('requester_name') aria-invalid="true" @enderror>
                        @error('requester_name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How to reach them <small class="muted">(optional)</small></span>
                        <input type="text" name="requester_contact" maxlength="150" placeholder="Email, phone or address" value="{{ old('requester_contact') }}" @error('requester_contact') aria-invalid="true" @enderror>
                        @error('requester_contact') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Staff member <small class="muted">(if they work here)</small></span>
                        <select name="user_id">
                            <option value="">—</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Received</span>
                        <input type="date" name="received_on" required value="{{ old('received_on', today()->toDateString()) }}" @error('received_on') aria-invalid="true" @enderror>
                        @error('received_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Their request</span>
                        <textarea name="details" rows="3" required maxlength="2000" @error('details') aria-invalid="true" @enderror>{{ old('details') }}</textarea>
                        @error('details') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Who answers it <small class="muted">(optional)</small></span>
                        <select name="assigned_to_id">
                            <option value="">—</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('assigned_to_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary">Log it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
