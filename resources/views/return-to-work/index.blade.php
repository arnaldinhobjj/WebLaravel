@extends('layouts.app')

@section('title', 'Return to work')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Return to work</h2>
            <p class="page-sub">After sick leave, talk to the person about how they are and whether anything should change. Sick leave from the last {{ \App\Models\ReturnToWorkInterview::DUE_WITHIN_DAYS }} days shows here until it has an interview.</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Interviews">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('return-to-work.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }}
                @if ($key === 'due' && $due->isNotEmpty()) <span class="tab-count">{{ $due->count() }}</span> @endif
            </a>
        @endforeach
    </nav>

    @if ($tab === 'due')
        @if ($due->isEmpty())
            <div class="empty-state"><p><strong>No interviews due.</strong></p><p class="muted">Approved sick leave shows here once it has ended.</p></div>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Who</th><th>Off sick</th><th class="num">Days</th><th>Back since</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($due as $leave)
                            @php $bag = $errors->getBag('rtw'.$leave->id); @endphp
                            <tr id="leave-{{ $leave->id }}">
                                <td class="nowrap"><strong>{{ $leave->user->name }}</strong></td>
                                <td class="wide-cell">{{ $leave->period() }} @if ($leave->reason) <br><span class="muted small">{{ $leave->reason }}</span> @endif</td>
                                <td class="num">{{ $leave->days }}</td>
                                <td class="nowrap">{{ $leave->ends_on->copy()->addDay()->format('D j M') }}</td>
                                <td class="nowrap">
                                    <details class="action-done" @if ($bag->any()) open @endif>
                                        <summary class="btn btn-sm btn-primary">Record interview</summary>
                                        <form method="POST" action="{{ route('return-to-work.store', $leave) }}" class="action-done-form rtw-form">
                                            @csrf
                                            <label class="field"><span>Held on</span>
                                                <input type="date" name="held_on" required max="{{ today()->toDateString() }}" value="{{ $bag->any() ? old('held_on') : today()->toDateString() }}">
                                                @if ($bag->has('held_on')) <p class="field-error">{{ $bag->first('held_on') }}</p> @endif
                                            </label>
                                            <fieldset class="plain-fieldset"><legend>Fit to work?</legend>
                                                <label class="check"><input type="radio" name="fit_for_work" value="1" @checked(! $bag->any() || old('fit_for_work') === '1')> Yes</label>
                                                <label class="check"><input type="radio" name="fit_for_work" value="0" @checked($bag->any() && old('fit_for_work') === '0')> Not fully</label>
                                            </fieldset>
                                            <label class="field"><span>Adjustments</span>
                                                <input type="text" name="adjustments" maxlength="300" value="{{ $bag->any() ? old('adjustments') : '' }}" placeholder="e.g. Lighter duties for two weeks">
                                                @if ($bag->has('adjustments')) <p class="field-error">{{ $bag->first('adjustments') }}</p> @endif
                                            </label>
                                            <label class="field"><span>Notes</span>
                                                <textarea name="notes" rows="3" maxlength="2000">{{ $bag->any() ? old('notes') : '' }}</textarea>
                                            </label>
                                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                                        </form>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        @if ($done->isEmpty())
            <div class="empty-state"><p><strong>No interviews yet.</strong></p></div>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Held</th><th>Who</th><th>Off sick</th><th>Outcome</th><th>By</th></tr></thead>
                    <tbody>
                        @foreach ($done as $interview)
                            <tr>
                                <td class="nowrap">{{ $interview->held_on->format('j M Y') }}</td>
                                <td class="nowrap"><strong>{{ $interview->leaveRequest->user->name }}</strong></td>
                                <td class="nowrap">{{ $interview->leaveRequest->period() }}</td>
                                <td class="wide-cell">
                                    <span @class(['pill', 'pill-pass' => $interview->fit_for_work, 'status-waiting' => ! $interview->fit_for_work])>{{ $interview->fit_for_work ? 'Fit to work' : 'Adjustments' }}</span>
                                    @if ($interview->adjustments) <br><span class="small">{{ $interview->adjustments }}</span> @endif
                                    @if ($interview->notes) <br><span class="muted small">{{ $interview->notes }}</span> @endif
                                </td>
                                <td class="nowrap">{{ $interview->interviewer?->name ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $done->links() }}
        @endif
    @endif
@endsection
