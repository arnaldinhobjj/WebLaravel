@extends('layouts.app')

@section('title', 'Maintenance')

@php
    $link = fn (array $changes) => route('maintenance.index', array_filter(array_merge(['tab' => $tab === 'due' ? null : $tab, 'mine' => $mine ? 1 : null, 'q' => $term], $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Maintenance <x-icon name="settings" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Recurring checks and servicing, in the order they are due.@if ($overdue > 0) <strong class="text-danger">{{ $overdue }} overdue.</strong>@endif</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ $link(['mine' => $mine ? null : 1]) }}" @class(['view-chip', 'is-active' => $mine]) @if ($mine) aria-current="page" @endif><x-icon name="user" :size="14" /> Assigned to me</a>
            @can('maintenance.create')
                <a href="{{ route('maintenance.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New task</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Maintenance">
        @foreach (\App\Http\Controllers\MaintenanceController::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'due' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('maintenance.index') }}" class="filters">
        @if ($tab !== 'due') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        @if ($mine) <input type="hidden" name="mine" value="1"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search tasks</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Task or asset" autocomplete="off">
        </label>
        <button type="submit" class="btn">Search</button>
    </form>

    @if ($tasks->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>{{ $tab === 'due' ? 'Nothing due in the next '.\App\Models\MaintenanceTask::DUE_SOON_DAYS.' days.' : 'No maintenance tasks yet.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Task</th><th>Asset</th><th>How often</th><th>Next</th><th>Last done</th><th>Assigned to</th><th><span class="sr-only">Mark done</span></th></tr></thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr>
                            <td><a href="{{ route('maintenance.show', $task) }}"><strong>{{ $task->name }}</strong></a></td>
                            <td>{{ $task->asset ?? '—' }}</td>
                            <td>{{ $task->intervalLabel() }}</td>
                            <td>@include('maintenance._due')</td>
                            <td class="nowrap">{{ $task->last_done_on?->format('j M Y') ?? 'Never' }}</td>
                            <td>{{ $task->assignee?->name ?? '—' }}</td>
                            <td>
                                @if ($task->canBeDoneBy($me))
                                    <form method="POST" action="{{ route('maintenance.done', $task) }}">
                                        @csrf
                                        <input type="hidden" name="done_on" value="{{ today()->toDateString() }}">
                                        <button type="submit" class="btn btn-sm" title="Log it as done today"><x-icon name="check" :size="14" /> Done today</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $tasks->links() }}
    @endif
@endsection
