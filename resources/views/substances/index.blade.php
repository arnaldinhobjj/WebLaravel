@extends('layouts.app')

@section('title', 'Hazardous substances')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Hazardous substances <x-icon name="alert-triangle" :size="26" class="title-icon" /></h2>
            <p class="page-sub">What is kept on site that can harm people or the environment (COSHH): its hazards, where it is stored and how to handle it. Each assessment is reviewed every {{ \App\Models\Substance::REVIEW_EVERY_MONTHS }} months.</p>
        </div>
        @can('substances.create')
            <div class="page-head-actions">
                <a href="{{ route('substances.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add a substance</a>
            </div>
        @endcan
    </div>

    <nav class="tabs" aria-label="Substances">
        @foreach (\App\Models\Substance::TABS as $key => $label)
            <a href="{{ route('substances.index', array_filter(['tab' => $key === 'current' ? null : $key, 'q' => $term, 'hazard' => $hazard])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('substances.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'current') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name, supplier or store" autocomplete="off">
        </label>
        <label class="field-inline">
            <span class="sr-only">Hazard</span>
            <select name="hazard">
                <option value="">Any hazard</option>
                @foreach (\App\Models\Substance::HAZARDS as $value => $label)
                    <option value="{{ $value }}" @selected($hazard === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($substances->isEmpty())
        <div class="empty-state">
            <x-icon name="alert-triangle" :size="28" />
            <p><strong>{{ $tab === 'review' ? 'No reviews due in the next '.\App\Models\Substance::DUE_SOON_DAYS.' days.' : 'Nothing here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Substance</th><th>Hazards</th><th>Stored</th><th>{{ $tab === 'archived' ? 'No longer kept since' : 'Next review' }}</th></tr></thead>
                <tbody>
                    @foreach ($substances as $substance)
                        <tr>
                            <td>
                                <a href="{{ route('substances.show', $substance) }}"><strong>{{ $substance->name }}</strong></a>
                                @if ($substance->supplier) <br><span class="muted small">{{ $substance->supplier }}</span> @endif
                            </td>
                            <td><span class="pill-row">@include('substances._hazards')</span></td>
                            <td>{{ $substance->stored_at }}@if ($substance->quantity) <span class="muted small">· {{ $substance->quantity }}</span>@endif</td>
                            <td class="nowrap">
                                @if ($tab === 'archived')
                                    {{ $substance->archived_at->format('j M Y') }}
                                @else
                                    @include('substances._review')
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $substances->links() }}
    @endif
@endsection
