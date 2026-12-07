@extends('layouts.app')

@section('title', 'Permits to work')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Permits to work <x-icon name="shield" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Hot work, confined spaces, work at height, isolations and digging need a permit that someone else approves.</p>
        </div>
        <div class="page-head-actions">
            @can('work_permits.create')
                <a href="{{ route('permits.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Ask for a permit</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Permits">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('permits.index', $key === 'active' ? [] : ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($permits->isEmpty())
        <div class="empty-state">
            <x-icon name="shield" :size="28" />
            <p><strong>No permits here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Permit</th><th>Where</th><th>From</th><th>Until</th><th>By</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($permits as $permit)
                        <tr>
                            <td><a href="{{ route('permits.show', $permit) }}"><strong>{{ $permit->reference() }}</strong></a> {{ $permit->title }} <span class="muted small">{{ $permit->typeLabel() }}</span></td>
                            <td>{{ $permit->place() }}</td>
                            <td class="nowrap">{{ $permit->starts_at->format('D j M, H:i') }}</td>
                            <td class="nowrap">{{ $permit->ends_at->format($permit->ends_at->isSameDay($permit->starts_at) ? 'H:i' : 'D j M, H:i') }}</td>
                            <td>{{ $permit->done_by }}</td>
                            <td class="nowrap">@include('permits._status')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $permits->links() }}
    @endif
@endsection
