@extends('layouts.app')

@section('title', 'PPE')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">PPE <x-icon name="shield" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Protective equipment given to people, its size, and when it should be replaced.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <nav class="tabs" aria-label="PPE">
                @foreach (\App\Models\PpeIssue::TABS as $key => $label)
                    <a href="{{ route('ppe.index', array_filter(['tab' => $key === 'due' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                        {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('ppe.index') }}" class="filters">
                @if ($tab !== 'due') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
                <label class="field-inline directory-search">
                    <span class="sr-only">Search by person</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $term }}" placeholder="Person" autocomplete="off">
                </label>
            </form>

            @if ($issues->isEmpty())
                <div class="empty-state">
                    <x-icon name="shield" :size="28" />
                    <p><strong>{{ $tab === 'due' ? 'Nothing due for replacement in the next 30 days.' : 'Nothing here.' }}</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Person</th><th>Item</th><th>Issued</th><th>{{ $tab === 'returned' ? 'Handed back' : 'Replace by' }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($issues as $issue)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('ppe.person', $issue->user_id) }}">{{ $issue->person?->name ?? '—' }}</a></td>
                                    <td>{{ $issue->label() }}</td>
                                    <td class="nowrap">{{ $issue->issued_on->format('j M Y') }}</td>
                                    <td class="nowrap">
                                        @if ($tab === 'returned')
                                            {{ $issue->returned_on->format('j M Y') }}
                                        @else
                                            @include('ppe._replace-by')
                                        @endif
                                    </td>
                                    <td class="nowrap">@include('ppe._actions', ['backToTab' => $tab === 'due' ? '' : $tab])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $issues->links() }}
            @endif
        </div>

        @can('ppe.create')
            <aside class="ticket-sidebar">
                @include('ppe._issue-form')
            </aside>
        @endcan
    </div>
@endsection
