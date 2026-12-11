@extends('layouts.app')

@section('title', 'Fire risk assessment · '.$assessment->building->name)

@section('content')
    <a href="{{ route('fire-risk.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Fire risk assessments</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $assessment->building->name }} · {{ $assessment->assessed_on->format('j M Y') }}</h2>
            <p class="page-sub">By {{ $assessment->assessor }} · @include('fire-risk._risk', ['level' => $assessment->risk_level]) · @if ($isCurrent) @include('fire-risk._review') @else <span class="pill status-closed">Superseded</span> @endif</p>
            @if ($assessment->summary)
                <p>{{ $assessment->summary }}</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Actions</h3>
            @if ($assessment->actions->isEmpty())
                <p class="muted">No actions recorded.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Action</th><th>Priority</th><th>Due</th><th>Done</th></tr></thead>
                        <tbody>
                            @foreach ($assessment->actions as $action)
                                <tr>
                                    <td>{{ $action->description }} @if ($action->note) <div class="muted small">{{ $action->note }}</div> @endif</td>
                                    <td class="nowrap">{{ \App\Models\FireRiskAction::PRIORITIES[$action->priority]['label'] ?? $action->priority }}</td>
                                    <td class="nowrap">
                                        @if ($action->isOverdue()) <span class="due-badge is-overdue">Overdue since {{ $action->due_on->format('j M Y') }}</span> @else {{ $action->due_on->format('j M Y') }} @endif
                                    </td>
                                    <td>
                                        @if ($action->done_on)
                                            {{ $action->done_on->format('j M Y') }} <span class="muted small">{{ $action->doneBy?->name }}</span>
                                        @elsecan('fire_safety.edit')
                                            <form method="POST" action="{{ route('fire-risk.actions.done', [$assessment, $action]) }}" class="inline-form">
                                                @csrf
                                                <input type="text" name="note" maxlength="300" placeholder="What was done (optional)" aria-label="What was done">
                                                <button type="submit" class="btn btn-sm">Done</button>
                                            </form>
                                        @else
                                            <span class="muted">Open</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($assessment->earlierOpenActions()->isNotEmpty())
                <h3 class="sub-title">Still open from earlier assessments</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Action</th><th>Raised</th><th>Due</th><th>Done</th></tr></thead>
                        <tbody>
                            @foreach ($assessment->earlierOpenActions() as $action)
                                <tr>
                                    <td>{{ $action->description }} <div class="muted small">{{ \App\Models\FireRiskAction::PRIORITIES[$action->priority]['label'] ?? $action->priority }}</div></td>
                                    <td class="nowrap"><a href="{{ route('fire-risk.show', $action->assessment) }}">{{ $action->assessment->assessed_on->format('j M Y') }}</a></td>
                                    <td class="nowrap">
                                        @if ($action->isOverdue()) <span class="due-badge is-overdue">Overdue since {{ $action->due_on->format('j M Y') }}</span> @else {{ $action->due_on->format('j M Y') }} @endif
                                    </td>
                                    <td>
                                        @can('fire_safety.edit')
                                            <form method="POST" action="{{ route('fire-risk.actions.done', [$action->assessment, $action]) }}" class="inline-form">
                                                @csrf
                                                <input type="hidden" name="from" value="{{ $assessment->id }}">
                                                <input type="text" name="note" maxlength="300" placeholder="What was done (optional)" aria-label="What was done">
                                                <button type="submit" class="btn btn-sm">Done</button>
                                            </form>
                                        @else
                                            <span class="muted">Open</span>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($history->isNotEmpty())
                <h3 class="sub-title">Other assessments of {{ $assessment->building->name }}</h3>
                <ul class="plain-list">
                    @foreach ($history as $other)
                        <li><a href="{{ route('fire-risk.show', $other) }}">{{ $other->assessed_on->format('j M Y') }}</a> · {{ $other->assessor }} · {{ \App\Models\FireRiskAssessment::RISK_LEVELS[$other->risk_level] ?? $other->risk_level }} risk</li>
                    @endforeach
                </ul>
            @endif
        </div>
        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fire-risk.actions.store', $assessment) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an action</h3>
                    <label class="field">
                        <span>What needs doing</span>
                        <textarea name="description" rows="2" maxlength="300" required @error('description', 'action') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description', 'action') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Priority</span>
                            <select name="priority">
                                @foreach (\App\Models\FireRiskAction::PRIORITIES as $value => $priority)
                                    <option value="{{ $value }}" @selected(old('priority', 'medium') === $value)>{{ $priority['label'] }} ({{ $priority['days'] }} days)</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Due <small class="muted">(optional)</small></span>
                            <input type="date" name="due_on" value="{{ old('due_on') }}" @error('due_on', 'action') aria-invalid="true" @enderror>
                            @error('due_on', 'action') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
