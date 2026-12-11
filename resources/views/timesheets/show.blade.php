@extends('layouts.app')

@section('title', 'Timesheet: '.$timesheet->user->name)

@section('content')
    <a href="{{ route('timesheets.index', ['tab' => 'approve']) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Timesheets</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $timesheet->user->name }}: week of {{ $timesheet->week_starts_on->format('j M Y') }}</h2>
            <p class="page-sub">@include('timesheets._status') · {{ rtrim(rtrim(number_format($timesheet->totalHours(), 2), '0'), '.') }} hours</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Day</th><th>Hours</th><th>Note</th></tr></thead>
                    <tbody>
                        @forelse ($timesheet->entries as $entry)
                            <tr>
                                <td class="nowrap">{{ $entry->worked_on->format('D j M') }}</td>
                                <td class="nowrap">{{ rtrim(rtrim((string) $entry->hours, '0'), '.') }}</td>
                                <td>{{ $entry->note }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="muted">No hours put down.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($timesheet->decidedBy)
                <p class="muted small">{{ $timesheet->status === 'approved' ? 'Approved' : 'Sent back' }} by {{ $timesheet->decidedBy->name }}, {{ $timesheet->decided_at->format('j M Y') }}@if ($timesheet->decision_note): {{ $timesheet->decision_note }}@endif</p>
            @endif
        </div>
        @if ($mayDecide)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('timesheets.decide', $timesheet) }}" class="card">
                    @csrf
                    <input type="hidden" name="submitted_at" value="{{ $timesheet->submitted_at?->format('Y-m-d H:i:s') }}">
                    <h3 class="sub-title">Decide</h3>
                    <fieldset class="field">
                        <legend>Decision</legend>
                        <label class="check"><input type="radio" name="decision" value="approved" @checked(old('decision', 'approved') === 'approved')> Approve</label>
                        <label class="check"><input type="radio" name="decision" value="rejected" @checked(old('decision') === 'rejected')> Send back</label>
                    </fieldset>
                    <label class="field">
                        <span>Note <small class="muted">(needed when sending back)</small></span>
                        <textarea name="decision_note" rows="2" maxlength="500" @error('decision_note', 'decision') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                        @error('decision_note', 'decision') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Save decision</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
