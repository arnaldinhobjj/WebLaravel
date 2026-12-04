@extends('layouts.app')

@section('title', $task->name)

@section('content')
    <a href="{{ route('maintenance.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Maintenance</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $task->name }}</h2>
            <p class="page-sub">{{ $task->asset ? $task->asset.' · ' : '' }}{{ $task->intervalLabel() }} · @include('maintenance._due')</p>
        </div>
        <div class="page-head-actions">
            @can('work_orders.create')
                <a href="{{ route('work-orders.create', ['maintenance_task' => $task->id]) }}" class="btn"><x-icon name="wrench" :size="16" /> Raise a work order</a>
            @endcan
            @can('maintenance.edit')
                <a href="{{ route('maintenance.edit', $task) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card ticket-description">
                <dl class="profile-facts">
                    @if ($task->building)
                        <dt>Building</dt><dd>@can('buildings.view')<a href="{{ route('buildings.show', $task->building) }}">{{ $task->building->label() }}</a>@else{{ $task->building->label() }}@endcan</dd>
                    @endif
                    @if ($task->equipment)
                        <dt>Equipment</dt><dd>@can('equipment.view')<a href="{{ route('equipment.show', $task->equipment) }}">{{ $task->equipment->label() }}</a>@else{{ $task->equipment->label() }}@endcan</dd>
                    @endif
                    <dt>Assigned to</dt><dd>{{ $task->assignee?->name ?? 'Nobody' }}</dd>
                    <dt>Last done</dt><dd>{{ $task->last_done_on?->format('j M Y') ?? 'Never' }}</dd>
                    <dt>Next due</dt><dd>{{ $task->next_due_on->format('l j F Y') }}</dd>
                </dl>
                @if ($task->instructions)
                    <h3 class="sub-title">Instructions</h3>
                    <div class="prose">{!! nl2br(e($task->instructions)) !!}</div>
                @endif
            </div>

            <h3 class="sub-title">Log</h3>
            @if ($task->logs->isEmpty())
                <p class="muted">Not done yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Done on</th><th>By</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach ($task->logs as $log)
                                <tr>
                                    <td class="nowrap">{{ $log->done_on->format('j M Y') }}</td>
                                    <td>{{ $log->user?->name ?? 'Someone' }}</td>
                                    <td>{{ $log->note ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($canMarkDone)
                <div class="card">
                    <h3 class="sub-title">Mark as done</h3>
                    <form method="POST" action="{{ route('maintenance.done', $task) }}" class="details-form">
                        @csrf
                        <label class="field">
                            <span>Done on</span>
                            <input type="date" name="done_on" required max="{{ today()->toDateString() }}" value="{{ old('done_on', today()->toDateString()) }}">
                            @error('done_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small>(optional)</small></span>
                            <textarea name="note" rows="3" maxlength="500" placeholder="Readings, parts replaced, anything odd">{{ old('note') }}</textarea>
                            @error('note') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <p class="muted small">The next due date moves to {{ $task->every_days }} {{ str('day')->plural($task->every_days) }} after this date.</p>
                        <button type="submit" class="btn btn-primary"><x-icon name="check" :size="16" /> Log it</button>
                    </form>
                </div>
            @endif
            @can('maintenance.delete')
                <form method="POST" action="{{ route('maintenance.destroy', $task) }}" data-confirm="Remove {{ $task->name }} and its log from the schedule?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this task</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
