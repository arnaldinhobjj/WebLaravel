@extends('layouts.app')

@section('title', 'Complaints')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Complaints</h2>
            <p class="page-sub">Complaints from customers and the public. Acknowledge each within {{ \App\Models\Complaint::ACKNOWLEDGE_WITHIN_WORKING_DAYS }} working days and answer within {{ \App\Models\Complaint::RESPOND_WITHIN_WORKING_DAYS }}. If they aren’t satisfied with the answer, escalate it: it reopens with another {{ \App\Models\Complaint::RESPOND_WITHIN_WORKING_DAYS }} working days.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Open</span><strong>{{ $openCount }}</strong></div>
        <div class="card stat-card"><span class="muted">Not acknowledged</span><strong>{{ $toAcknowledge }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $overdueCount > 0])><span class="muted">Overdue</span><strong>{{ $overdueCount }}</strong></div>
        <div class="card stat-card"><span class="muted">Upheld this year</span><strong>{{ $upheldThisYear }} of {{ $resolvedThisYear }}</strong></div>
    </div>

    @php($logs = auth()->user()->can('complaints.create'))
    <div @class(['ticket-layout' => $logs])>
        <div>
            <nav class="tabs" aria-label="Complaints">
                @foreach (\App\Models\Complaint::TABS as $key => $label)
                    <a href="{{ route('complaints.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($complaints->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'overdue' ? 'Nothing overdue.' : 'No complaints here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Complaint</th><th>From</th><th>Received</th><th>{{ $tab === 'resolved' ? 'Outcome' : 'Answer by' }}</th><th>Owner</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($complaints as $complaint)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('complaints.show', $complaint) }}">{{ $complaint->reference() }}: {{ $complaint->summary }}</a><div class="muted small">{{ \App\Models\Complaint::CATEGORIES[$complaint->category] ?? $complaint->category }} · {{ \App\Models\Complaint::CHANNELS[$complaint->channel] ?? $complaint->channel }}</div></td>
                                    <td>{{ $complaint->complainant }}</td>
                                    <td class="nowrap">{{ $complaint->received_on->format('j M Y') }}</td>
                                    <td class="nowrap">
                                        @if ($tab === 'resolved')
                                            {{ $complaint->outcomeLabel() }}<div class="muted small">{{ $complaint->resolved_on?->format('j M Y') }}</div>
                                        @else
                                            <span @class(['due-badge', 'is-overdue' => $complaint->isResponseLate()])>{{ $complaint->respondBy()->format('j M') }}</span>
                                            @if (! $complaint->acknowledged_on) <div @class(['muted small' => ! $complaint->isAcknowledgementLate(), 'due-badge is-overdue' => $complaint->isAcknowledgementLate()])>acknowledge by {{ $complaint->acknowledgeBy()->format('j M') }}</div> @endif
                                        @endif
                                    </td>
                                    <td>{{ $complaint->owner?->name ?? '—' }}</td>
                                    <td><span @class(['pill', 'status-waiting' => $complaint->status === 'open', 'pill-fail' => $complaint->status === 'escalated', 'status-closed' => $complaint->status === 'resolved'])>{{ $complaint->statusLabel() }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($logs)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('complaints.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a complaint</h3>
                    <label class="field">
                        <span>From</span>
                        <input type="text" name="complainant" required maxlength="150" value="{{ old('complainant') }}" @error('complainant') aria-invalid="true" @enderror>
                        @error('complainant') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How to reach them <small class="muted">(optional)</small></span>
                        <input type="text" name="contact" maxlength="150" value="{{ old('contact') }}">
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Received</span>
                            <input type="date" name="received_on" required value="{{ old('received_on', today()->toDateString()) }}" @error('received_on') aria-invalid="true" @enderror>
                            @error('received_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>By</span>
                            <select name="channel" required>
                                @foreach (\App\Models\Complaint::CHANNELS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('channel', 'email') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>About</span>
                        <select name="category" required>
                            @foreach (\App\Models\Complaint::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(old('category', 'service') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>In a few words</span>
                        <input type="text" name="summary" required maxlength="150" value="{{ old('summary') }}" @error('summary') aria-invalid="true" @enderror>
                        @error('summary') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What they’re unhappy about</span>
                        <textarea name="details" rows="4" required maxlength="3000" @error('details') aria-invalid="true" @enderror>{{ old('details') }}</textarea>
                        @error('details') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Owner <small class="muted">(optional)</small></span>
                        <select name="owner_id">
                            <option value="">—</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('owner_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary">Log it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
