@extends('layouts.app')

@section('title', $contract->title)

@section('content')
    <a href="{{ route('contracts.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Contracts</a>

    @php
        $end = $contract->currentEnd();
        $noticeBy = $contract->hasEnded() ? null : $contract->noticeBy();
    @endphp

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $contract->title }}</h2>
            <p class="page-sub">{{ $contract->supplier->name }} · @include('contracts._state')</p>
        </div>
        <div class="page-head-actions">
            @can('contracts.edit')
                <a href="{{ route('contracts.edit', $contract) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    @if ($noticeBy !== null && $contract->needsDecision())
        <p class="notice notice-warning">
            @if ($noticeBy->lt(today()))
                The notice date ({{ $noticeBy->format('j M Y') }}) has passed: this contract {{ $contract->auto_renews ? 'renews' : 'runs' }} until {{ $end->format('j M Y') }}{{ $contract->auto_renews ? ' and then renews again unless notice is given' : '' }}.
            @elseif ($contract->auto_renews)
                Give notice by <strong>{{ $noticeBy->format('j M Y') }}</strong> ({{ $noticeBy->diffForHumans() }}), or it renews on {{ $end->format('j M Y') }} for {{ $contract->renewal_months }} {{ str('month')->plural($contract->renewal_months) }}.
            @else
                It ends on {{ $end->format('j M Y') }}. To extend it, agree a new term by <strong>{{ $noticeBy->format('j M Y') }}</strong>.
            @endif
        </p>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($contract->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($contract->notes)) !!}</div>
            @else
                <p class="muted">No notes.</p>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="profile-facts">
                    <dt>Supplier</dt><dd>@can('suppliers.view')<a href="{{ route('suppliers.show', $contract->supplier) }}">{{ $contract->supplier->name }}</a>@else{{ $contract->supplier->name }}@endcan</dd>
                    @if ($contract->reference)<dt>Reference</dt><dd>{{ $contract->reference }}</dd>@endif
                    <dt>Started</dt><dd>{{ $contract->starts_on->format('j M Y') }}</dd>
                    <dt>{{ $contract->hasEnded() ? 'Ended' : 'Term ends' }}</dt><dd>{{ $end?->format('j M Y') ?? 'Open-ended' }}</dd>
                    <dt>Renewal</dt><dd>{{ $contract->auto_renews ? "By itself, for {$contract->renewal_months} ".str('month')->plural($contract->renewal_months) : 'Doesn’t renew by itself' }}</dd>
                    <dt>Notice</dt><dd>{{ $contract->notice_days }} {{ str('day')->plural($contract->notice_days) }}@if ($noticeBy) · by {{ $noticeBy->format('j M Y') }}@endif</dd>
                    <dt>A year</dt><dd>{{ $contract->annual_value_cents === null ? '—' : \App\Models\PurchaseOrder::money($contract->annual_value_cents) }}</dd>
                    <dt>Owner</dt><dd>{{ $contract->owner?->name ?? '—' }}</dd>
                </dl>
            </div>
            @can('contracts.delete')
                <form method="POST" action="{{ route('contracts.destroy', $contract) }}" data-confirm="Remove {{ $contract->title }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this contract</button></p>
                </form>
            @endcan
            <x-custom-field-values area="contracts" :record="$contract" />
        </aside>
    </div>
@endsection
