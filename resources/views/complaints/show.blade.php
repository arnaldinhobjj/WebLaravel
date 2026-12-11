@extends('layouts.app')

@section('title', $complaint->reference())

@php($money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents))

@section('content')
    <a href="{{ route('complaints.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Complaints</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $complaint->reference() }}: {{ $complaint->summary }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $complaint->status === 'open', 'pill-fail' => $complaint->status === 'escalated', 'status-closed' => $complaint->status === 'resolved'])>{{ $complaint->statusLabel() }}</span>
                @if ($complaint->isOpen()) <span @class(['due-badge', 'is-overdue' => $complaint->isResponseLate()])>answer by {{ $complaint->respondBy()->format('D j M') }}</span> @endif
            </p>
        </div>
    </div>

    @php($edits = auth()->user()->can('complaints.edit'))
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                <dt>From</dt><dd>{{ $complaint->complainant }}@if ($complaint->contact) · {{ $complaint->contact }}@endif</dd>
                <dt>Received</dt><dd>{{ $complaint->received_on->format('D j M Y') }} by {{ mb_strtolower(\App\Models\Complaint::CHANNELS[$complaint->channel] ?? $complaint->channel) }}</dd>
                <dt>About</dt><dd>{{ \App\Models\Complaint::CATEGORIES[$complaint->category] ?? $complaint->category }}</dd>
                <dt>Complaint</dt><dd>{!! nl2br(e($complaint->details)) !!}</dd>
                <dt>Owner</dt><dd>{{ $complaint->owner?->name ?? 'Nobody yet' }}</dd>
                <dt>Acknowledged</dt>
                <dd>
                    @if ($complaint->acknowledged_on)
                        {{ $complaint->acknowledged_on->format('j M Y') }}
                    @else
                        <span @class(['due-badge', 'is-overdue' => $complaint->isAcknowledgementLate()])>not yet: by {{ $complaint->acknowledgeBy()->format('D j M') }}</span>
                    @endif
                </dd>
                @if ($complaint->escalated_on) <dt>Escalated</dt><dd>{{ $complaint->escalated_on->format('j M Y') }}: {{ $complaint->escalation_note }}</dd> @endif
                @if ($complaint->outcome)
                    <dt>{{ $complaint->isOpen() ? 'Earlier answer' : 'Outcome' }}</dt><dd>{{ $complaint->outcomeLabel() }}@if ($complaint->resolved_on), {{ $complaint->resolved_on->format('j M Y') }}@endif</dd>
                    <dt>Response</dt><dd>{!! nl2br(e($complaint->response)) !!}</dd>
                    @if ($complaint->remedy_cents) <dt>Remedy</dt><dd>{{ $money($complaint->remedy_cents) }}</dd> @endif
                @endif
                <dt>Logged</dt><dd>{{ $complaint->created_at->format('j M Y') }}@if ($complaint->loggedBy) by {{ $complaint->loggedBy->name }}@endif</dd>
            </dl>
        </div>

        @if ($edits)
            <aside class="ticket-sidebar">
                @if ($complaint->isOpen())
                    @unless ($complaint->acknowledged_on)
                        <form method="POST" action="{{ route('complaints.acknowledge', $complaint) }}" class="card">
                            @csrf
                            <h3 class="sub-title">Acknowledged</h3>
                            <label class="field">
                                <span>On</span>
                                <input type="date" name="acknowledged_on" required value="{{ old('acknowledged_on', today()->toDateString()) }}" @error('acknowledged_on', 'acknowledge') aria-invalid="true" @enderror>
                                @error('acknowledged_on', 'acknowledge') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-sm">Save</button>
                        </form>
                    @endunless

                    <form method="POST" action="{{ route('complaints.assign', $complaint) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Owner</h3>
                        <label class="field">
                            <span>Person</span>
                            <select name="owner_id">
                                <option value="">Nobody yet</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected($complaint->owner_id === $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>

                    <form method="POST" action="{{ route('complaints.resolve', $complaint) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Answer and resolve</h3>
                        <label class="field">
                            <span>Outcome</span>
                            <select name="outcome" required>
                                @foreach (\App\Models\Complaint::OUTCOMES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('outcome') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>What you told them</span>
                            <textarea name="response" rows="4" maxlength="3000" @error('response', 'resolve') aria-invalid="true" @enderror>{{ old('response') }}</textarea>
                            @error('response', 'resolve') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Goodwill or refund, £ <small class="muted">(optional)</small></span>
                            <input type="text" name="remedy" inputmode="decimal" value="{{ old('remedy') }}" @error('remedy', 'resolve') aria-invalid="true" @enderror>
                            @error('remedy', 'resolve') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Resolve</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('complaints.escalate', $complaint) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Not satisfied?</h3>
                        <label class="field">
                            <span>What they said</span>
                            <textarea name="escalation_note" rows="3" maxlength="1000" @error('escalation_note', 'escalate') aria-invalid="true" @enderror>{{ old('escalation_note') }}</textarea>
                            @error('escalation_note', 'escalate') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Escalate and reopen</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
