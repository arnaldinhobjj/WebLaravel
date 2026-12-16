@extends('layouts.app')

@section('title', 'Inspection schedule')

@section('content')
    <a href="{{ route('inspections.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Inspections</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Inspection schedule</h2>
            <p class="page-sub">Checklists that come round on a schedule, who does them and when they’re due. Finishing one moves it on to the next date.</p>
        </div>
    </div>

    @if ($schedules->isEmpty())
        <div class="empty-state"><p><strong>Nothing scheduled yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Checklist</th><th>Where</th><th>How often</th><th>Who</th><th>Next due</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($schedules as $schedule)
                        <tr id="schedule-{{ $schedule->id }}">
                            <td><strong>{{ $schedule->template->name }}</strong></td>
                            <td>{{ collect([$schedule->building?->name, $schedule->location])->filter()->implode(' · ') ?: '—' }}</td>
                            <td>{{ $schedule->frequencyLabel() }}</td>
                            <td>{{ $schedule->assignee?->name ?? 'Anyone' }}</td>
                            <td>
                                <span @class(['pill', 'pill-fail' => $schedule->state() === 'overdue', 'status-in_progress' => $schedule->state() === 'soon', 'status-open' => $schedule->state() === 'later'])>
                                    {{ $schedule->state() === 'overdue' ? 'Overdue since' : 'Due' }} {{ $schedule->next_due_on->format('j M Y') }}
                                </span>
                            </td>
                            <td><div class="visitor-actions">
                                @can('inspections.create')
                                    <form method="POST" action="{{ route('inspections.schedule.start', $schedule) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm @if ($schedule->state() !== 'later') btn-primary @endif">{{ $open->has($schedule->id) ? 'Carry on' : 'Start' }}</button>
                                    </form>
                                @endcan
                                @can('inspections.edit')
                                    <form method="POST" action="{{ route('inspections.schedule.destroy', $schedule) }}" data-confirm="Stop scheduling {{ $schedule->template->name }}? Past inspections are kept.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-btn danger small">Remove</button>
                                    </form>
                                @endcan
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="page-head calendar-head">
        <h3 class="sub-title">{{ $month->format('F Y') }}</h3>
        <div class="page-head-actions">
            <a href="{{ route('inspections.schedule', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Previous month">‹</a>
            <a href="{{ route('inspections.schedule') }}" class="btn btn-sm">This month</a>
            <a href="{{ route('inspections.schedule', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}" class="btn btn-sm" aria-label="Next month">›</a>
        </div>
    </div>
    <div class="card calendar" role="table" aria-label="Inspections due in {{ $month->format('F Y') }}">
        <div class="cal-row cal-head" role="row">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dayName)
                <div role="columnheader">{{ $dayName }}</div>
            @endforeach
        </div>
        @foreach ($weeks as $week)
            <div class="cal-row" role="row">
                @foreach ($week as $day)
                    <div @class(['cal-day', 'is-other-month' => ! $day->isSameMonth($month), 'is-today' => $day->isToday()]) role="cell">
                        <span class="cal-date">{{ $day->day }}</span>
                        @foreach ($calendar[$day->toDateString()] ?? [] as $schedule)
                            @php $late = $day->lt(today()) || ($day->isToday() && $schedule->state() === 'overdue'); @endphp
                            <a href="#schedule-{{ $schedule->id }}" @class(['cal-entry', 'cal-maintenance' => $late, 'cal-shift' => ! $late]) title="{{ $schedule->template->name }}{{ $schedule->assignee ? ' · '.$schedule->assignee->name : '' }}">
                                <span class="cal-label">{{ $schedule->state() === 'overdue' && $day->isToday() ? 'Overdue: ' : '' }}{{ $schedule->template->name }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>

    @can('inspections.edit')
        @if ($templates->isNotEmpty())
            <details class="card visitor-register" @if ($errors->any()) open @endif>
                <summary><x-icon name="plus" :size="16" /> Schedule a checklist</summary>
                <form method="POST" action="{{ route('inspections.schedule.store') }}" class="visitor-form">
                    @csrf
                    <div class="field-row">
                        <label class="field">
                            <span>Checklist</span>
                            <select name="inspection_template_id" required>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}" @selected((string) old('inspection_template_id') === (string) $template->id)>{{ $template->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Building <small>(optional)</small></span>
                            <select name="building_id">
                                <option value="">None</option>
                                @foreach ($buildings as $building)
                                    <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Where <small>(optional)</small></span>
                            <input type="text" name="location" maxlength="160" value="{{ old('location') }}" placeholder="e.g. Canteen">
                        </label>
                    </div>
                    <div class="field-row">
                        <label class="field">
                            <span>Every</span>
                            <span class="field-inline">
                                <input type="number" name="interval" min="1" max="365" required value="{{ old('interval', 1) }}" aria-label="How many">
                                <select name="unit" aria-label="Days, weeks, months or years">
                                    @foreach (\App\Models\InspectionSchedule::UNITS as $unit => $label)
                                        <option value="{{ $unit }}" @selected(old('unit', 'month') === $unit)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </span>
                            @error('interval') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>First due</span>
                            <input type="date" name="next_due_on" required value="{{ old('next_due_on', today()->toDateString()) }}">
                            @error('next_due_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Who does it</span>
                            <select name="assignee_id">
                                <option value="">Anyone who inspects</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('assignee_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="form-actions"><button type="submit" class="btn btn-primary">Schedule</button></div>
                </form>
            </details>
        @endif
    @endcan
@endsection
