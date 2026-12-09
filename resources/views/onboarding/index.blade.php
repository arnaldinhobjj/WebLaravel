@extends('layouts.app')

@section('title', 'Onboarding')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Onboarding <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">A checklist for each new starter, made from the standard task list. Tick tasks off as they are done.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">In progress</h3>
            @if ($open->isEmpty())
                <p class="muted">Nobody is being onboarded right now.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>New starter</th><th>Starts</th><th>Progress</th></tr></thead>
                        <tbody>
                            @foreach ($open as $list)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('onboarding.show', $list) }}"><strong>{{ $list->user?->name ?? 'Former member of staff' }}</strong></a></td>
                                    <td class="nowrap">{{ $list->starts_on->format('D j M Y') }}</td>
                                    <td class="nowrap">
                                        <progress class="onboarding-progress" max="{{ $list->items_count }}" value="{{ $list->done_count }}"></progress>
                                        {{ $list->done_count }} of {{ $list->items_count }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($finished->isNotEmpty())
                <h3 class="sub-title">Finished</h3>
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($finished as $list)
                            <li><a href="{{ route('onboarding.show', $list) }}">{{ $list->user?->name ?? 'Former member of staff' }}</a> <span class="muted">· started {{ $list->starts_on->format('j M Y') }} · all {{ $list->items_count }} tasks done</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <h3 class="sub-title">Standard task list</h3>
            <div class="card">
                @if ($tasks->isEmpty())
                    <p class="muted">No tasks yet.</p>
                @else
                    <ol class="onboarding-tasks">
                        @foreach ($tasks as $task)
                            <li>
                                <span>{{ $task->title }}</span>
                                @can('onboarding.edit')
                                    <form method="POST" action="{{ route('onboarding.tasks.destroy', $task) }}" data-confirm="Take “{{ $task->title }}” off the standard list?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-btn danger small">Remove</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ol>
                @endif
                @can('onboarding.edit')
                    <form method="POST" action="{{ route('onboarding.tasks.store') }}" class="inline-add">
                        @csrf
                        <input type="text" name="title" maxlength="120" required placeholder="Add a task, e.g. Order a laptop" aria-label="New task" @error('title', 'task') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-sm">Add</button>
                    </form>
                    @error('title', 'task') <p class="field-error">{{ $message }}</p> @enderror
                @endcan
            </div>
        </div>

        @can('onboarding.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('onboarding.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">New starter</h3>
                    <label class="field">
                        <span>Who</span>
                        <select name="user_id" required @error('user_id') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>First day</span>
                        <input type="date" name="starts_on" required value="{{ old('starts_on', today()->toDateString()) }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Start checklist</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
