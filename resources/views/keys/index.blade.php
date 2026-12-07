@extends('layouts.app')

@section('title', 'Keys')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Keys <x-icon name="key" :size="26" class="title-icon" /></h2>
            <p class="page-sub">The physical keys, what they open, and who has a copy.</p>
        </div>
        <div class="page-head-actions">
            @can('keys.create')
                <a href="{{ route('keys.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add a key</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Keys">
        @foreach (\App\Models\SiteKey::TABS as $key => $label)
            <a href="{{ route('keys.index', array_filter(['tab' => $key === 'all' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('keys.index') }}" class="filters">
        @if ($tab !== 'all') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search keys</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Key number, door or holder" autocomplete="off">
        </label>
    </form>

    @if ($keys->isEmpty())
        <div class="empty-state">
            <x-icon name="key" :size="28" />
            <p><strong>No keys here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Key</th><th>Opens</th><th>Where</th><th class="num">In</th><th>Out with</th></tr></thead>
                <tbody>
                    @foreach ($keys as $siteKey)
                        <tr>
                            <td class="nowrap"><a href="{{ route('keys.show', $siteKey) }}"><strong>{{ $siteKey->code }}</strong></a> @if ($siteKey->restricted)<span class="pill pill-fail">Restricted</span>@endif</td>
                            <td>{{ $siteKey->opens }}</td>
                            <td>{{ $siteKey->building?->label() ?? '—' }}</td>
                            <td class="num nowrap">{{ $siteKey->available() }} of {{ $siteKey->copies }}</td>
                            <td>
                                @forelse ($siteKey->out as $issue)
                                    {{ $issue->holder->name }}@if ($issue->due_back_on) <span @class(['due-badge', 'is-overdue' => $issue->isOverdue()])>{{ $issue->isOverdue() ? 'Overdue' : 'Due' }} {{ $issue->due_back_on->format('j M') }}</span>@endif{{ $loop->last ? '' : ',' }}
                                @empty
                                    <span class="muted">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
