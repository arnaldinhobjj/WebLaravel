@extends('layouts.app')

@section('title', $system->reference)

@section('content')
    <a href="{{ route('pressure.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Pressure systems</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $system->reference }} {{ $system->name }}</h2>
            <p class="page-sub">{{ $system->kindLabel() }}{{ $system->place() ? ' · '.$system->place() : '' }}{{ $system->safe_limit_bar ? ' · safe limit '.rtrim(rtrim(number_format($system->safe_limit_bar, 2), '0'), '.').' bar' : '' }} · @include('pressure._status')</p>
        </div>
    </div>

    @if ($system->status() === 'unsafe')
        <div class="notice notice-warning"><p><strong>Do not use. Found unsafe on {{ $system->lastExamination->examined_on->format('j M Y') }}: {{ $system->lastExamination->findings }}</strong> Keep it out of use until it has been repaired and examined again.</p></div>
    @elseif ($system->status() === 'no_scheme' && $system->retired_on === null)
        <div class="notice notice-warning"><p>It has no written scheme of examination. It mustn’t be used until a competent person has drawn one up.</p></div>
    @endif

    @php($edits = auth()->user()->can('pressure.edit'))
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                <dt>Written scheme</dt>
                <dd>{{ $system->hasScheme() ? $system->scheme_ref.' by '.$system->scheme_by.($system->scheme_on ? ', '.$system->scheme_on->format('j M Y') : '') : 'None' }}</dd>
                <dt>Examined</dt><dd>{{ \App\Models\PressureSystem::EXAM_MONTHS[$system->exam_months] ?? 'Every '.$system->exam_months.' months' }}</dd>
                <dt>Last examined</dt><dd>{{ $system->lastExamination?->examined_on->format('j M Y') ?? 'Never' }}</dd>
                @if ($system->nextDueOn())
                    <dt>Next examination by</dt><dd>{{ $system->nextDueOn()->format('j M Y') }}</dd>
                @endif
            </dl>

            <h3 class="sub-title" id="examinations">Examinations</h3>
            @error('files') <p class="field-error">{{ $message }}</p> @enderror
            @error('files.*') <p class="field-error">{{ $message }}</p> @enderror
            @if ($system->examinations->isEmpty())
                <p class="muted">None recorded.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Examiner</th><th>Findings</th></tr></thead>
                        <tbody>
                            @foreach ($system->examinations as $exam)
                                <tr>
                                    <td class="nowrap">{{ $exam->examined_on->format('j M Y') }}@if ($exam->report_ref) <div class="muted small">{{ $exam->report_ref }}</div>@endif<x-exam-reports type="pressure_examination" :id="$exam->id" :files="$reports[(string) $exam->id] ?? collect()" :can-add="$canEdit" /></td>
                                    <td>
                                        <span @class(['pill', 'pill-pass' => $exam->result === 'safe', 'status-waiting' => $exam->result === 'repairs', 'pill-fail' => $exam->result === 'unsafe'])>{{ $exam->resultLabel() }}</span>
                                        @if ($exam->result === 'repairs')
                                            <div class="muted small">{{ $exam->repairs_done_on ? 'Done '.$exam->repairs_done_on->format('j M Y') : 'By '.$exam->repairs_by->format('j M Y') }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $exam->examiner }}</td>
                                    <td>
                                        {{ $exam->findings }}
                                        @if ($edits && $exam->repairsOutstanding())
                                            <form method="POST" action="{{ route('pressure.repaired', [$system, $exam]) }}" class="filters">
                                                @csrf
                                                <label class="field-inline"><span>Repaired on</span> <input type="date" name="repairs_done_on" required max="{{ today()->toDateString() }}" value="{{ old('repairs_done_on', today()->toDateString()) }}"></label>
                                                <button type="submit" class="btn btn-sm">Mark done</button>
                                            </form>
                                            @error('repairs_done_on', 'repairs') <p class="field-error">{{ $message }}</p> @enderror
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @if ($edits)
            <aside class="ticket-sidebar">
                @if ($system->retired_on === null && $system->hasScheme())
                    <form method="POST" action="{{ route('pressure.examinations.store', $system) }}" class="card" enctype="multipart/form-data">
                        @csrf
                        <h3 class="sub-title">Record an examination</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="examined_on" required max="{{ today()->toDateString() }}" value="{{ old('examined_on', today()->toDateString()) }}" @error('examined_on', 'examination') aria-invalid="true" @enderror>
                                @error('examined_on', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Report ref <small class="muted">(optional)</small></span>
                                <input type="text" name="report_ref" maxlength="40" value="{{ old('report_ref') }}">
                            </label>
                        </div>
                        <fieldset class="field">
                            <legend>Result</legend>
                            @foreach (\App\Models\PressureExamination::RESULTS as $key => $label)
                                <label class="check"><input type="radio" name="result" value="{{ $key }}" @checked(old('result', 'safe') === $key)> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <label class="field">
                            <span>Repairs needed by <small class="muted">(if it asks for repairs)</small></span>
                            <input type="date" name="repairs_by" value="{{ old('repairs_by') }}" @error('repairs_by', 'examination') aria-invalid="true" @enderror>
                            @error('repairs_by', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Examiner</span>
                            <input type="text" name="examiner" maxlength="120" required value="{{ old('examiner') }}" @error('examiner', 'examination') aria-invalid="true" @enderror>
                            @error('examiner', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Findings <small class="muted">(needed unless it’s safe)</small></span>
                            <textarea name="findings" rows="2" maxlength="500" @error('findings', 'examination') aria-invalid="true" @enderror>{{ old('findings') }}</textarea>
                            @error('findings', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Report <small class="muted">(any document or photo, not a program; optional)</small></span>
                            <input type="file" name="report" @error('report', 'examination') aria-invalid="true" @enderror>
                            @error('report', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save examination</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('pressure.update', $system) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('pressure._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('pressure.retire', $system) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $system->retired_on ? 'Bring back into use' : 'Retire this system' }}</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
