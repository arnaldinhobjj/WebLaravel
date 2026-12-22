@extends('layouts.app')

@section('title', 'Contracts')

@php
    $link = fn (array $changes) => route('contracts.index', array_filter(array_merge(['tab' => $tab === 'running' ? null : $tab, 'q' => $term, 'supplier' => $supplier], $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Contracts <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                Agreements with suppliers and when to decide on them. Running contracts: <strong>{{ \App\Models\PurchaseOrder::money($yearly) }}</strong> a year.
                @if ($counts['decide'] > 0) <strong class="text-danger">{{ $counts['decide'] }} to decide on soon.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            <x-export-links :url="route('reports.exports.register', 'contracts')" />
            @can('contracts.create')
                <a href="{{ route('contracts.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New contract</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Contracts">
        @foreach (\App\Models\Contract::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'running' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('contracts.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'running') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search contracts</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Title or reference" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Supplier</span>
            <select name="supplier">
                <option value="">Any</option>
                @foreach ($suppliers as $choice)
                    <option value="{{ $choice->id }}" @selected($supplier === $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($contracts->isEmpty())
        <div class="empty-state">
            <x-icon name="list-checks" :size="28" />
            <p><strong>{{ $tab === 'decide' ? 'Nothing to decide on in the next '.\App\Models\Contract::DECIDE_WITHIN_DAYS.' days.' : 'No contracts here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Contract</th><th>Supplier</th><th>State</th><th>Notice by</th><th>Owner</th><th class="num">A year</th><x-custom-field-headings :columns="$customColumns" /></tr></thead>
                <tbody>
                    @foreach ($contracts as $contract)
                        @php $noticeBy = $contract->hasEnded() ? null : $contract->noticeBy(); @endphp
                        <tr>
                            <td><a href="{{ route('contracts.show', $contract) }}"><strong>{{ $contract->title }}</strong></a>@if ($contract->reference) <span class="muted small">{{ $contract->reference }}</span>@endif</td>
                            <td>{{ $contract->supplier->name }}</td>
                            <td class="nowrap">@include('contracts._state')</td>
                            <td class="nowrap">
                                @if ($noticeBy === null)
                                    <span class="muted">—</span>
                                @else
                                    <span @class(['due-badge', 'is-overdue' => $noticeBy->lt(today())])>{{ $noticeBy->format('j M Y') }}</span>
                                @endif
                            </td>
                            <td>{{ $contract->owner?->name ?? '—' }}</td>
                            <td class="num nowrap">{{ $contract->annual_value_cents === null ? '—' : \App\Models\PurchaseOrder::money($contract->annual_value_cents) }}</td>
                            <x-custom-field-cells :columns="$customColumns" :record="$contract" />
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
