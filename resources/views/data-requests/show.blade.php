@extends('layouts.app')

@section('title', $dataRequest->reference())

@section('content')
    <a href="{{ route('data-requests.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Data requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $dataRequest->reference() }}: {{ $dataRequest->kindLabel() }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $dataRequest->isOpen(), 'pill-pass' => $dataRequest->status === 'done', 'pill-fail' => $dataRequest->status === 'refused', 'status-closed' => $dataRequest->status === 'withdrawn'])>{{ $dataRequest->statusLabel() }}</span>
                @if ($dataRequest->isOpen() && $dataRequest->dueOn())
                    <span @class(['due-badge', 'is-overdue' => $dataRequest->isOverdue()])>{{ $dataRequest->isOverdue() ? 'overdue since' : 'due by' }} {{ $dataRequest->dueOn()->format('j M Y') }}</span>
                @endif
            </p>
        </div>
    </div>

    @php($edits = auth()->user()->can('data_requests.edit') && $dataRequest->isOpen())
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                <dt>From</dt><dd>{{ $dataRequest->requester_name }}@if ($dataRequest->requester_contact) · {{ $dataRequest->requester_contact }}@endif</dd>
                @if ($dataRequest->user) <dt>Staff member</dt><dd>{{ $dataRequest->user->name }}</dd> @endif
                <dt>Request</dt><dd>{!! nl2br(e($dataRequest->details)) !!}</dd>
                <dt>Received</dt><dd>{{ $dataRequest->received_on->format('D j M Y') }}</dd>
                @if ($dataRequest->identity_requested_on) <dt>ID asked for</dt><dd>{{ $dataRequest->identity_requested_on->format('j M Y') }}</dd> @endif
                @if ($dataRequest->identity_verified_on) <dt>ID checked</dt><dd>{{ $dataRequest->identity_verified_on->format('j M Y') }}</dd> @endif
                @if ($dataRequest->isExtended()) <dt>Extended</dt><dd>{{ $dataRequest->extended_on->format('j M Y') }}: {{ $dataRequest->extension_reason }}</dd> @endif
                <dt>Due</dt><dd>{{ $dataRequest->dueOn()?->format('D j M Y') ?? 'Clock stopped until their ID arrives' }}</dd>
                <dt>With</dt><dd>{{ $dataRequest->assignedTo?->name ?? 'Nobody yet' }}</dd>
                @if ($dataRequest->closed_on) <dt>Closed</dt><dd>{{ $dataRequest->closed_on->format('j M Y') }}</dd> @endif
                @if ($dataRequest->outcome) <dt>Outcome</dt><dd>{!! nl2br(e($dataRequest->outcome)) !!}</dd> @endif
                <dt>Logged</dt><dd>{{ $dataRequest->created_at->format('j M Y') }}@if ($dataRequest->loggedBy) by {{ $dataRequest->loggedBy->name }}@endif</dd>
            </dl>
        </div>

        @if ($edits)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('data-requests.identity', $dataRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Proof of identity</h3>
                    <p class="muted small">Asking for ID stops the clock; it starts again from the day it arrives.</p>
                    <label class="field">
                        <span>On</span>
                        <input type="date" name="on" required value="{{ old('on', today()->toDateString()) }}" @error('on', 'identity') aria-invalid="true" @enderror>
                        @error('on', 'identity') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="form-actions">
                        @unless ($dataRequest->identity_requested_on)
                            <button type="submit" name="step" value="requested" class="btn btn-sm">We asked for ID</button>
                        @endunless
                        @unless ($dataRequest->identity_verified_on)
                            <button type="submit" name="step" value="verified" class="btn btn-sm">ID checked</button>
                        @endunless
                    </div>
                </form>

                <form method="POST" action="{{ route('data-requests.assign', $dataRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Who answers it</h3>
                    <label class="field">
                        <span>Person</span>
                        <select name="assigned_to_id">
                            <option value="">Nobody yet</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected($dataRequest->assigned_to_id === $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-sm">Save</button>
                </form>

                @if ($dataRequest->canBeExtended())
                    <form method="POST" action="{{ route('data-requests.extend', $dataRequest) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Extend by two months</h3>
                        <label class="field">
                            <span>Why it’s complex</span>
                            <textarea name="extension_reason" rows="2" required maxlength="500" @error('extension_reason', 'extend') aria-invalid="true" @enderror>{{ old('extension_reason') }}</textarea>
                            @error('extension_reason', 'extend') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Extend</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('data-requests.close', $dataRequest) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Close it</h3>
                    <label class="field">
                        <span>How it ended</span>
                        <select name="status" required>
                            @foreach (['done', 'refused', 'withdrawn'] as $status)
                                <option value="{{ $status }}" @selected(old('status', 'done') === $status)>{{ \App\Models\DataRequest::STATUSES[$status] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>What was sent or done, or why it was refused</span>
                        <textarea name="outcome" rows="3" maxlength="1000" @error('outcome', 'close') aria-invalid="true" @enderror>{{ old('outcome') }}</textarea>
                        @error('outcome', 'close') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Close</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
