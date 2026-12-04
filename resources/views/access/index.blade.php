@extends('layouts.app')

@section('title', 'Access control')

@php
    $link = fn (array $changes) => route('access.index', array_filter(array_merge(['tab' => $tab === 'active' ? null : $tab] + $filters, $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Access control <x-icon name="key" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Badges, keys and fobs: who holds them, what they open and which need collecting.@if ($counts['collect'] > 0) <strong class="text-danger">{{ $counts['collect'] }} expired and not returned.</strong>@endif</p>
        </div>
        <div class="page-head-actions">
            @can('access.create')
                <a href="{{ route('access.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Issue</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Access">
        @foreach (\App\Models\AccessCredential::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'active' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('access.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'active') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Number or holder" autocomplete="off">
        </label>
        <label class="field-inline">
            <span>Kind</span>
            <select name="kind">
                <option value="">Any</option>
                @foreach (\App\Models\AccessCredential::KINDS as $value => $label)
                    <option value="{{ $value }}" @selected($filters['kind'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn">Search</button></noscript>
    </form>

            @if ($credentials->isEmpty())
                <div class="empty-state">
                    <x-icon name="key" :size="28" />
                    <p><strong>Nothing here.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Number</th><th>Holder</th><th>Opens</th><th>Issued</th><th>State</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($credentials as $credential)
                                <tr>
                                    <td class="nowrap">
                                        @can('access.edit')<a href="{{ route('access.edit', $credential) }}"><strong>{{ $credential->number }}</strong></a>@else<strong>{{ $credential->number }}</strong>@endcan
                                        <br><span class="muted small">{{ \App\Models\AccessCredential::KINDS[$credential->kind] }}</span>
                                    </td>
                                    <td>@can('directory.view')<a href="{{ route('directory.show', $credential->holder) }}">{{ $credential->holder->name }}</a>@else{{ $credential->holder->name }}@endcan</td>
                                    <td>{{ $credential->areasLabel() }}</td>
                                    <td class="nowrap">{{ $credential->issued_on->format('j M Y') }}</td>
                                    <td>@include('access._state')</td>
                                    <td>
                                        @can('access.edit')
                                            @if ($credential->returned_on === null && $credential->lost_on === null)
                                                <div class="row-actions">
                                                    <form method="POST" action="{{ route('access.close', $credential) }}">
                                                        @csrf
                                                        <input type="hidden" name="outcome" value="returned">
                                                        <button type="submit" class="btn btn-sm">Returned</button>
                                                    </form>
                                                    <form method="POST" action="{{ route('access.close', $credential) }}" data-confirm="Record {{ $credential->number }} as lost?">
                                                        @csrf
                                                        <input type="hidden" name="outcome" value="lost">
                                                        <button type="submit" class="btn btn-sm">Lost</button>
                                                    </form>
                                                </div>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $credentials->links() }}
            @endif

        @if ($visitorBadges !== null)
                <div class="card visitor-badges">
                    <h3 class="sub-title">Visitor badges out</h3>
                    @if ($visitorBadges->isEmpty())
                        <p class="muted small">No visitor badges out.</p>
                    @else
                        <ul class="plain-list">
                            @foreach ($visitorBadges as $visitor)
                                <li><strong>{{ $visitor->badge }}</strong> · {{ $visitor->name }}@if ($visitor->company) <span class="muted">({{ $visitor->company }})</span>@endif <span class="muted small">since {{ $visitor->arrived_at->format($visitor->arrived_at->isToday() ? 'H:i' : 'j M H:i') }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                    <p class="small"><a href="{{ route('visitors.index', ['view' => 'on_site']) }}">Visitors on site</a></p>
                </div>
        @endif
@endsection
