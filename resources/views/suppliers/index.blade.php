@extends('layouts.app')

@section('title', 'Suppliers')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Suppliers <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who Fort Vale buys from, who to call there and whether they may still be ordered from.</p>
        </div>
        <div class="page-head-actions">
            <x-export-links :url="route('reports.exports.register', 'suppliers')" />
            @can('suppliers.create')
                <a href="{{ route('suppliers.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New supplier</a>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('suppliers.index') }}" class="filters" data-auto-submit>
        <label class="field-inline directory-search">
            <span class="sr-only">Search suppliers</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name, contact or account" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Category</span>
            <select name="category">
                <option value="">Any</option>
                @foreach (\App\Models\Supplier::CATEGORIES as $value => $label)
                    <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="field-inline">
            <span>Status</span>
            <select name="status">
                <option value="">Any</option>
                @foreach (\App\Models\Supplier::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($suppliers->isEmpty())
        <div class="empty-state">
            <x-icon name="package" :size="28" />
            <p><strong>{{ $term === '' && $category === null && $status === null ? 'No suppliers yet.' : 'No supplier matches.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Supplier</th><th>Category</th><th>Status</th><th>Score</th><th>Contact</th><th>Account</th>@can('purchase_orders.view')<th>Open orders</th>@endcan<x-custom-field-headings :columns="$customColumns" /></tr></thead>
                <tbody>
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td>
                                <a href="{{ route('suppliers.show', $supplier) }}"><strong>{{ $supplier->name }}</strong></a>
                                @if ($supplier->expired_certificates_count > 0)
                                    <span class="pill pill-fail">{{ $supplier->expired_certificates_count }} {{ str('certificate')->plural($supplier->expired_certificates_count) }} expired</span>
                                @elseif ($supplier->expiring_certificates_count > 0)
                                    <span class="pill status-waiting">{{ $supplier->expiring_certificates_count }} {{ str('certificate')->plural($supplier->expiring_certificates_count) }} running out</span>
                                @endif
                            </td>
                            <td>{{ $supplier->categoryLabel() }}</td>
                            <td>@include('suppliers._status')</td>
                            <td class="nowrap">
                                @include('suppliers._score', ['score' => $supplier->ratings_count > 0 ? \App\Models\Supplier::overallScore((float) $supplier->ratings_avg_quality, (float) $supplier->ratings_avg_delivery, (float) $supplier->ratings_avg_price) : null])
                                @if ($supplier->ratings_count > 0) <small class="muted">({{ $supplier->ratings_count }})</small> @endif
                            </td>
                            <td>
                                {{ $supplier->contact_name ?? '—' }}
                                @if ($supplier->phone) <br><a href="tel:{{ preg_replace('/[^\d+]/', '', $supplier->phone) }}" class="muted small">{{ $supplier->phone }}</a> @endif
                            </td>
                            <td>{{ $supplier->account_number ?? '—' }}</td>
                            @can('purchase_orders.view')
                                <td>
                                    @if ($supplier->open_orders_count > 0)
                                        <a href="{{ route('purchase-orders.index', ['supplier' => $supplier->id]) }}">{{ $supplier->open_orders_count }}</a>
                                    @else
                                        <span class="muted">0</span>
                                    @endif
                                </td>
                            @endcan
                            <x-custom-field-cells :columns="$customColumns" :record="$supplier" />
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
