@extends('layouts.app')

@section('title', 'Equipment')

@php
    $link = fn (array $changes) => route('equipment.index', array_filter(array_merge(['tab' => $tab === 'all' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Equipment <x-icon name="wrench" :size="26" class="title-icon" /></h2>
            <p class="page-sub">What Fort Vale owns, where it is and who has it.</p>
        </div>
        <div class="page-head-actions">
            <x-export-links :url="route('reports.exports.register', 'equipment')" />
            @can('equipment.create')
                <a href="{{ route('imports.show', 'equipment') }}" class="btn">Import CSV</a>
                <a href="{{ route('equipment.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add equipment</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Equipment">
        @foreach (\App\Models\Equipment::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'all' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('equipment.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'all') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search equipment</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Name, asset tag or serial" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Category</span>
            <select name="category">
                <option value="">Any</option>
                @foreach (\App\Models\Equipment::CATEGORIES as $value => $label)
                    <option value="{{ $value }}" @selected($filters['category'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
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
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

    @if ($equipment->isEmpty())
        <div class="empty-state">
            <x-icon name="wrench" :size="28" />
            <p><strong>No equipment here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Asset tag</th><th>Equipment</th><th>Status</th><th>Where</th><th>With</th><th>Warranty</th><x-custom-field-headings :columns="$customColumns" /></tr></thead>
                <tbody>
                    @foreach ($equipment as $item)
                        <tr>
                            <td class="nowrap"><a href="{{ route('equipment.show', $item) }}"><strong>{{ $item->asset_tag }}</strong></a></td>
                            <td>{{ $item->name }} <span class="muted small">{{ $item->categoryLabel() }}</span></td>
                            <td>
                                @include('equipment._status', ['equipment' => $item])
                                @if ($item->isCalibrationOverdue())
                                    <br><span class="due-badge is-overdue">Calibration overdue</span>
                                @elseif ($item->isCalibrationDueSoon())
                                    <br><span class="due-badge">Calibrate by {{ $item->calibrationDueOn()->format('j M') }}</span>
                                @endif
                            </td>
                            <td>{{ collect([$item->building?->label(), $item->location])->filter()->implode(' · ') ?: '—' }}</td>
                            <td>
                                {{ $item->assignedTo?->name ?? '—' }}
                                @if ($item->currentLoan?->due_back_on)
                                    <br><span @class(['due-badge', 'is-overdue' => $item->currentLoan->isOverdue()])>Due back {{ $item->currentLoan->due_back_on->format('j M') }}</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($item->warranty_ends_on)
                                    <span @class(['due-badge', 'is-overdue' => $item->warrantyEndsSoon()])>{{ $item->isUnderWarranty() ? 'Until '.$item->warranty_ends_on->format('j M Y') : 'Ended' }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <x-custom-field-cells :columns="$customColumns" :record="$item" />
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $equipment->links() }}
    @endif
@endsection
