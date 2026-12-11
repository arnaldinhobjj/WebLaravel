@extends('layouts.app')

@section('title', 'Domains and certificates')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Domains and certificates</h2>
            <p class="page-sub">Domain names and certificates, and when each runs out. Anything within {{ \App\Models\ItRenewal::SOON_DAYS }} days is flagged, even if it renews by itself, so someone checks it did. Retire one once it’s no longer needed.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $expired > 0])><span class="muted">Run out</span><strong>{{ $expired }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $soon > 0])><span class="muted">In the next {{ \App\Models\ItRenewal::SOON_DAYS }} days</span><strong>{{ $soon }}</strong></div>
        <div class="card stat-card"><span class="muted">In the next 90 days</span><strong>{{ $within90 }}</strong></div>
        <div class="card stat-card"><span class="muted">Renewed by hand</span><strong>{{ $manual }}</strong></div>
    </div>

    @php($adds = auth()->user()->can('renewals.create'))
    <div @class(['ticket-layout' => $adds])>
        <div>
            <nav class="tabs" aria-label="Domains and certificates">
                <a href="{{ route('renewals.index', ['kind' => $kind]) }}" @class(['tab', 'is-active' => $tab === 'active']) @if ($tab === 'active') aria-current="page" @endif>In use</a>
                <a href="{{ route('renewals.index', ['tab' => 'retired', 'kind' => $kind]) }}" @class(['tab', 'is-active' => $tab === 'retired']) @if ($tab === 'retired') aria-current="page" @endif>Retired</a>
            </nav>

            <form method="GET" class="filters" data-auto-submit>
                @if ($tab === 'retired') <input type="hidden" name="tab" value="retired"> @endif
                <label class="field-inline">
                    <span>Kind</span>
                    <select name="kind">
                        <option value="">All</option>
                        @foreach (\App\Models\ItRenewal::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button type="submit" class="btn btn-sm">Filter</button></noscript>
            </form>

            @if ($renewals->isEmpty())
                <div class="empty-state"><p><strong>Nothing here.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Name</th><th>Kind</th><th>{{ $tab === 'active' ? 'Runs out' : 'Retired' }}</th><th>Renews</th><th>Who</th></tr></thead>
                        <tbody>
                            @foreach ($renewals as $renewal)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('renewals.show', $renewal) }}">{{ $renewal->name }}</a>@if ($renewal->used_for)<div class="muted small">{{ $renewal->used_for }}</div>@endif</td>
                                    <td>{{ $renewal->kindLabel() }}@if ($renewal->provider)<div class="muted small">{{ $renewal->provider }}</div>@endif</td>
                                    <td class="nowrap">
                                        @if ($renewal->isActive())
                                            <span @class(['due-badge', 'is-overdue' => $renewal->isExpired() || $renewal->isExpiringSoon()])>{{ $renewal->expires_on->format('j M Y') }}</span>
                                            @if ($renewal->isExpired()) <div class="muted small">ran out {{ -$renewal->daysLeft() }} {{ str('day')->plural(-$renewal->daysLeft()) }} ago</div>
                                            @elseif ($renewal->isExpiringSoon()) <div class="muted small">{{ $renewal->daysLeft() }} {{ str('day')->plural($renewal->daysLeft()) }} left</div>
                                            @endif
                                        @else
                                            {{ $renewal->retired_on?->format('j M Y') }}
                                        @endif
                                    </td>
                                    <td>{{ $renewal->auto_renews ? 'By itself' : 'By hand' }}</td>
                                    <td>{{ $renewal->owner?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($adds)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('renewals.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add one</h3>
                    @include('renewals._fields', ['renewal' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
