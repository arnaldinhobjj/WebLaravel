@extends('layouts.app')

@section('title', 'Leavers')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Leavers <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">A checklist for each leaver, made from the standard task list, with the keys, equipment, locker, parking permit and badges they still have to hand back.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">In progress</h3>
            @if ($open->isEmpty())
                <p class="muted">Nobody is leaving right now.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Leaver</th><th>Last day</th><th>Progress</th></tr></thead>
                        <tbody>
                            @foreach ($open as $list)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('leavers.show', $list) }}"><strong>{{ $list->user?->name ?? 'Former member of staff' }}</strong></a></td>
                                    <td class="nowrap">{{ $list->leaves_on->format('D j M Y') }}</td>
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
                            <li><a href="{{ route('leavers.show', $list) }}">{{ $list->user?->name ?? 'Former member of staff' }}</a> <span class="muted">· left {{ $list->leaves_on->format('j M Y') }} · all {{ $list->items_count }} tasks done</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($exitSummary !== null && $exitSummary['interviews'] > 0)
                <h3 class="sub-title">Why people leave <small class="muted">({{ $exitSummary['interviews'] }} exit {{ str('interview')->plural($exitSummary['interviews']) }} in the last {{ \App\Models\ExitInterview::SUMMARY_MONTHS }} months, HR only)</small></h3>
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($exitSummary['reasons'] as $reason => $count)
                            <li>{{ \App\Models\ExitInterview::REASONS[$reason] ?? $reason }} <span class="muted">· {{ $count }}</span></li>
                        @endforeach
                    </ul>
                    <p class="muted small">Would come back: {{ collect(\App\Models\ExitInterview::WOULD_RETURN)->map(fn (string $label, string $value): string => $label.' '.($exitSummary['would_return'][$value] ?? 0))->implode(', ') }}</p>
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
                                    <form method="POST" action="{{ route('leavers.tasks.destroy', $task) }}" data-confirm="Take “{{ $task->title }}” off the standard list?">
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
                    <form method="POST" action="{{ route('leavers.tasks.store') }}" class="inline-add">
                        @csrf
                        <input type="text" name="title" maxlength="120" required placeholder="Add a task, e.g. Exit interview" aria-label="New task" @error('title', 'task') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-sm">Add</button>
                    </form>
                    @error('title', 'task') <p class="field-error">{{ $message }}</p> @enderror
                @endcan
            </div>
        </div>

        @can('onboarding.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('leavers.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Someone leaving</h3>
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
                        <span>Last day</span>
                        <input type="date" name="leaves_on" required value="{{ old('leaves_on', today()->toDateString()) }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Start checklist</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
