@extends('layouts.app')

@section('title', 'Meetings')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Meetings</h2>
            <p class="page-sub">Minutes of meetings and the actions agreed, each with an owner and a date.</p>
        </div>
        @can('meetings.create')
            <div class="page-head-actions">
                <a href="{{ route('meetings.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Write up a meeting</a>
            </div>
        @endcan
    </div>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('meetings.index') }}" class="filters">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search meetings</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Meeting title" autocomplete="off">
                </label>
            </form>

            @if ($meetings->isEmpty())
                <div class="empty-state"><p><strong>{{ $search !== '' ? 'No meetings match.' : 'No meetings written up yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Meeting</th><th class="num">Actions</th></tr></thead>
                        <tbody>
                            @foreach ($meetings as $meeting)
                                <tr>
                                    <td class="nowrap">{{ $meeting->held_on->format('j M Y') }}</td>
                                    <td class="wide-cell"><a href="{{ route('meetings.show', $meeting) }}">{{ $meeting->title }}</a></td>
                                    <td class="num nowrap">
                                        @if ($meeting->actions_count === 0)
                                            —
                                        @elseif ($meeting->open_actions_count === 0)
                                            <span class="pill pill-pass">All {{ $meeting->actions_count }} done</span>
                                        @else
                                            {{ $meeting->open_actions_count }} of {{ $meeting->actions_count }} open
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $meetings->links() }}
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Your actions</h3>
                @if ($myActions->isEmpty())
                    <p class="muted">Nothing open.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($myActions as $action)
                            <li>
                                <a href="{{ route('meetings.show', $action->meeting) }}#action-{{ $action->id }}">{{ $action->description }}</a>
                                <br><span class="muted small">{{ $action->meeting->title }}</span>
                                @if ($action->due_on) <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->isOverdue() ? 'Overdue' : 'Due' }} {{ $action->due_on->format('j M') }}</span> @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </aside>
    </div>
@endsection
