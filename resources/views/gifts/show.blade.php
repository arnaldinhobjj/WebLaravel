@extends('layouts.app')

@section('title', $gift->title())

@php($money = fn (int $cents): string => \App\Models\PurchaseOrder::money($cents))

@section('content')
    <a href="{{ route('gifts.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Gifts and hospitality</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $gift->title() }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $gift->isPending(), 'pill-pass' => $gift->status === 'approved', 'pill-fail' => $gift->status === 'declined', 'status-closed' => in_array($gift->status, ['noted', 'withdrawn'], true)])>{{ $gift->statusLabel() }}</span>
                @if ($gift->mustBeGivenBack()) <span @class(['due-badge', 'is-overdue' => $gift->isGiveBackOverdue()])>to give back</span> @endif
            </p>
        </div>
    </div>

    @php($me = auth()->user())
    @php($decides = $gift->canBeDecidedBy($me))
    @php($mine = $gift->user_id === $me->id)
    @php($givesBack = $gift->mustBeGivenBack() && ($mine || $me->can('gifts.manage')))
    @php($sidebar = $decides || ($mine && $gift->isPending()) || $givesBack)
    <div @class(['ticket-layout' => $sidebar])>
        <div>
            <dl class="facts card">
                <dt>What</dt><dd>{{ $gift->description }}</dd>
                <dt>{{ $gift->direction === 'received' ? 'Offered to' : 'Given by' }}</dt><dd>{{ $gift->user?->name ?? '—' }}</dd>
                <dt>{{ $gift->direction === 'received' ? 'From' : 'To' }}</dt><dd>{{ $gift->counterparty }}@if ($gift->supplier) · @can('suppliers.view')<a href="{{ route('suppliers.show', $gift->supplier) }}">{{ $gift->supplier->name }}</a>@else{{ $gift->supplier->name }}@endcan @endif</dd>
                <dt>When</dt><dd>{{ $gift->occurred_on->format('D j M Y') }}</dd>
                <dt>Worth</dt><dd>{{ $money($gift->value_cents) }}</dd>
                @if ($gift->reason) <dt>Why</dt><dd>{!! nl2br(e($gift->reason)) !!}</dd> @endif
                <dt>Declared</dt><dd>{{ $gift->created_at->format('j M Y') }}</dd>
                @if (in_array($gift->status, ['approved', 'declined'], true))
                    <dt>{{ $gift->statusLabel() }}</dt><dd>{{ $gift->decided_at?->format('j M Y') }}@if ($gift->decidedBy) by {{ $gift->decidedBy->name }}@endif</dd>
                @endif
                @if ($gift->decision_note) <dt>Note</dt><dd>{{ $gift->decision_note }}</dd> @endif
                @if ($gift->given_back_on) <dt>Given back</dt><dd>{{ $gift->given_back_on->format('j M Y') }}</dd> @endif
            </dl>

            @if ($earlier->isNotEmpty())
                <h3 class="sub-title">Also with {{ $gift->counterparty }} in the last year</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>What</th><th>Who</th><th class="num">Worth</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($earlier as $other)
                                <tr>
                                    <td class="nowrap">{{ $other->occurred_on->format('j M Y') }}</td>
                                    <td><a href="{{ route('gifts.show', $other) }}">{{ $other->kindLabel() }}</a>: {{ \Illuminate\Support\Str::limit($other->description, 80) }}</td>
                                    <td>{{ $other->user?->name ?? '—' }}</td>
                                    <td class="num nowrap">{{ $money($other->value_cents) }}</td>
                                    <td>{{ $other->statusLabel() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="3">Total</th><th class="num nowrap">{{ $money((int) $earlier->sum('value_cents')) }}</th><th></th></tr></tfoot>
                    </table>
                </div>
            @endif
        </div>

        @if ($sidebar)
            <aside class="ticket-sidebar">
                @if ($decides)
                    <form method="POST" action="{{ route('gifts.decide', $gift) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Decide</h3>
                        <label class="field">
                            <span>Note <small class="muted">(needed to decline)</small></span>
                            <textarea name="decision_note" rows="2" maxlength="300" @error('decision_note', 'decide') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                            @error('decision_note', 'decide') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="form-actions">
                            <button type="submit" name="decision" value="approved" class="btn btn-primary">Approve</button>
                            <button type="submit" name="decision" value="declined" class="btn">Decline</button>
                        </div>
                    </form>
                @endif
                @if ($givesBack)
                    <form method="POST" action="{{ route('gifts.give-back', $gift) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Given back</h3>
                        <label class="field">
                            <span>On</span>
                            <input type="date" name="given_back_on" required max="{{ today()->toDateString() }}" value="{{ old('given_back_on', today()->toDateString()) }}" @error('given_back_on', 'giveBack') aria-invalid="true" @enderror>
                            @error('given_back_on', 'giveBack') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn">Mark as given back</button>
                    </form>
                @endif
                @if ($mine && $gift->isPending())
                    <form method="POST" action="{{ route('gifts.withdraw', $gift) }}" class="card" data-confirm="Withdraw this declaration?">
                        @csrf
                        <button type="submit" class="link-btn danger">Withdraw it</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
