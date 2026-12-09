@extends('layouts.app')

@section('title', $meeting->title)

@section('content')
    <a href="{{ route('meetings.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Meetings</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $meeting->title }}</h2>
            <p class="page-sub">{{ $meeting->held_on->format('l j F Y') }} · written up by {{ $meeting->author?->name ?? 'someone who has left' }}</p>
        </div>
        @if ($canEdit)
            <div class="page-head-actions">
                <a href="{{ route('meetings.edit', $meeting) }}" class="btn">Edit</a>
            </div>
        @endif
    </div>

    <div class="ticket-layout">
        <div>
            @if ($meeting->notes)
                <div class="card prose">{!! nl2br(e($meeting->notes)) !!}</div>
            @endif

            <h3 class="sub-title" id="actions">Actions</h3>
            @if ($meeting->actions->isEmpty())
                <p class="muted">No actions.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th></th><th>Action</th><th>Who</th><th>By</th>@if ($canEdit)<th></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($meeting->actions as $action)
                                <tr id="action-{{ $action->id }}" @class(['is-muted' => $action->done_at])>
                                    <td>
                                        @if ($action->owner_id === auth()->id() || $canEdit)
                                            <form method="POST" action="{{ route('meetings.actions.toggle', [$meeting, $action]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm {{ $action->done_at ? '' : 'btn-primary' }}">{{ $action->done_at ? 'Reopen' : 'Done' }}</button>
                                            </form>
                                        @elseif ($action->done_at)
                                            <span class="pill pill-pass">Done</span>
                                        @endif
                                    </td>
                                    <td class="wide-cell">
                                        {{ $action->description }}
                                        @if ($action->done_at) <br><span class="muted small">Done {{ $action->done_at->format('j M') }}</span> @endif
                                    </td>
                                    <td class="nowrap">{{ $action->owner?->name ?? '—' }}</td>
                                    <td class="nowrap">
                                        @if ($action->due_on)
                                            <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->due_on->format('j M') }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @if ($canEdit)
                                        <td>
                                            <form method="POST" action="{{ route('meetings.actions.destroy', [$meeting, $action]) }}" data-confirm="Remove this action?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Who was there</h3>
                @if ($meeting->attendees->isEmpty())
                    <p class="muted">Not recorded.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($meeting->attendees as $person)
                            <li>{{ $person->name }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
            @if ($canEdit)
                <form method="POST" action="{{ route('meetings.actions.store', $meeting) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an action</h3>
                    <label class="field">
                        <span>What</span>
                        <input type="text" name="description" maxlength="300" required value="{{ old('description') }}" @error('description', 'action') aria-invalid="true" @enderror>
                        @error('description', 'action') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Who</span>
                        <select name="owner_id">
                            <option value="">Nobody yet</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('owner_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>By <small class="muted">(optional)</small></span>
                        <input type="date" name="due_on" value="{{ old('due_on') }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Add action</button>
                </form>
                <form method="POST" action="{{ route('meetings.destroy', $meeting) }}" data-confirm="Delete these minutes and their actions?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Delete this meeting</button></p>
                </form>
            @endif
        </aside>
    </div>
@endsection
