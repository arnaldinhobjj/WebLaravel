@extends('layouts.app')

@section('title', 'Work orders')

@php
    $link = fn (array $changes) => route('work-orders.index', array_filter(array_merge(['tab' => $tab === 'active' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Work orders <x-icon name="wrench" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Repairs, installs and other one-off jobs, soonest due first.@if ($overdue > 0) <strong class="text-danger">{{ $overdue }} late.</strong>@endif</p>
        </div>
        <div class="page-head-actions">
            @can('work_orders.create')
                <a href="{{ route('work-orders.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New work order</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Work orders">
        @foreach (\App\Models\WorkOrder::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'active' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('work-orders.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'active') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search work orders</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Title or place" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Building</span>
            <select name="building">
                <option value="">Any</option>
                @foreach ($buildings as $choice)
                    <option value="{{ $choice->id }}" @selected($filters['building'] === (string) $choice->id)>{{ $choice->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Priority</span>
            <select name="priority">
                <option value="">Any</option>
                @foreach (\App\Models\WorkOrder::PRIORITIES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['priority'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($orders->isEmpty())
        <div class="empty-state">
            <x-icon name="wrench" :size="28" />
            <p><strong>{{ $tab === 'done' ? 'Nothing finished yet.' : 'No work orders here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Work order</th><th>Building</th><th>Priority</th><th>Status</th><th>Due</th><th>Checklist</th><th>Assigned to</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td>
                                <a href="{{ route('work-orders.show', $order) }}"><strong>#{{ $order->id }} {{ $order->title }}</strong></a>
                                @if ($order->location) <br><span class="muted small">{{ $order->location }}</span> @endif
                            </td>
                            <td>{{ $order->building?->label() ?? '—' }}</td>
                            <td><span class="pill priority-{{ $order->priority }}">{{ \App\Models\WorkOrder::PRIORITIES[$order->priority] ?? $order->priority }}</span></td>
                            <td>@include('work-orders._status')</td>
                            <td class="nowrap">@include('work-orders._due')</td>
                            <td class="nowrap">{{ $order->items_count > 0 ? $order->done_items_count.' / '.$order->items_count : '—' }}</td>
                            <td>{{ $order->assignee?->name ?? 'Nobody yet' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    @endif
@endsection
