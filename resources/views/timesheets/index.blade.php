@extends('layouts.app')

@section('title', 'Timesheets')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Timesheets</h2>
            <p class="page-sub">Put down the hours you worked each day, Monday to Sunday, and send the week to your manager to approve.</p>
        </div>
    </div>

    @if ($mayApprove)
        <nav class="tabs" aria-label="Timesheets">
            @foreach (\App\Http\Controllers\TimesheetController::TABS as $key => $label)
                <a href="{{ route('timesheets.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @if ($tab === 'approve')
        @if ($waiting->isEmpty())
            <div class="empty-state"><p><strong>No timesheets waiting for you.</strong></p></div>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Person</th><th>Week of</th><th>Hours</th><th>Sent</th></tr></thead>
                    <tbody>
                        @foreach ($waiting as $timesheet)
                            <tr>
                                <td><a href="{{ route('timesheets.show', $timesheet) }}">{{ $timesheet->user->name }}</a></td>
                                <td class="nowrap">{{ $timesheet->week_starts_on->format('j M Y') }}</td>
                                <td class="nowrap">{{ rtrim(rtrim(number_format($timesheet->totalHours(), 2), '0'), '.') }}</td>
                                <td class="nowrap">{{ $timesheet->submitted_at?->format('j M, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        @php($editable = $timesheet === null || $timesheet->isEditable())
        <div class="filters">
            <a href="{{ route('timesheets.index', ['week' => $weekStart->subWeek()->toDateString()]) }}" class="btn btn-sm">← Previous week</a>
            <strong>Week of {{ $weekStart->format('j M Y') }}</strong>
            <a href="{{ route('timesheets.index', ['week' => $weekStart->addWeek()->toDateString()]) }}" class="btn btn-sm">Next week →</a>
            @if ($timesheet) @include('timesheets._status') @endif
        </div>

        @if ($timesheet?->status === 'rejected' && $timesheet->decision_note)
            <p class="notice">Sent back by {{ $timesheet->decidedBy?->name ?? 'your manager' }}: {{ $timesheet->decision_note }}</p>
        @endif

        <form method="POST" action="{{ route('timesheets.save', $weekStart->toDateString()) }}" class="card">
            @csrf
            @method('PUT')
            @error('hours', 'timesheet') <p class="field-error">{{ $message }}</p> @enderror
            <div class="table-scroll">
                <table class="access-table">
                    <thead><tr><th>Day</th><th>Rostered</th><th>Hours worked</th><th>Note</th></tr></thead>
                    <tbody>
                        @foreach (range(0, 6) as $offset)
                            @php($day = $weekStart->addDays($offset)->toDateString())
                            <tr>
                                <td class="nowrap">{{ $weekStart->addDays($offset)->format('D j M') }}</td>
                                <td class="nowrap muted">{{ isset($rostered[$day]) ? rtrim(rtrim(number_format($rostered[$day], 2), '0'), '.').' h' : '—' }}</td>
                                <td>
                                    <input type="number" name="hours[{{ $day }}]" min="0" max="{{ \App\Models\Timesheet::MAX_DAY_HOURS }}" step="0.25" aria-label="Hours on {{ $weekStart->addDays($offset)->format('l') }}"
                                        value="{{ old('hours.'.$day, isset($entries[$day]) ? rtrim(rtrim((string) $entries[$day]->hours, '0'), '.') : '') }}" @disabled(! $editable) @error('hours.'.$day, 'timesheet') aria-invalid="true" @enderror>
                                    @error('hours.'.$day, 'timesheet') <p class="field-error">{{ $message }}</p> @enderror
                                </td>
                                <td><input type="text" name="notes[{{ $day }}]" maxlength="200" aria-label="Note for {{ $weekStart->addDays($offset)->format('l') }}" value="{{ old('notes.'.$day, $entries[$day]->note ?? '') }}" @disabled(! $editable)></td>
                            </tr>
                        @endforeach
                    </tbody>
                    @if ($timesheet)
                        <tfoot><tr><th>Total</th><td></td><td><strong>{{ rtrim(rtrim(number_format($timesheet->totalHours(), 2), '0'), '.') }}</strong></td><td></td></tr></tfoot>
                    @endif
                </table>
            </div>
            @if ($editable)
                @can('timesheets.create')
                    <button type="submit" name="action" value="save" class="btn">Save draft</button>
                    <button type="submit" name="action" value="submit" class="btn btn-primary">Send for approval</button>
                @endcan
            @endif
        </form>
    @endif
@endsection
