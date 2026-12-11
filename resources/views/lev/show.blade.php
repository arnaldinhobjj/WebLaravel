@extends('layouts.app')

@section('title', $system->reference)

@section('content')
    <a href="{{ route('lev.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Extraction (LEV)</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $system->reference }} {{ $system->name }}</h2>
            <p class="page-sub">Takes away {{ $system->controls }}@if ($system->place()) · {{ $system->place() }} @endif @if ($system->design_velocity) · design face velocity {{ number_format($system->design_velocity, 2) }} m/s @endif · @include('lev._status')</p>
            @if ($system->status() === 'failed')
                <p class="field-error"><strong>This system failed its last examination{{ $system->lastExamination->findings ? ': '.$system->lastExamination->findings : '' }}. Stop the work it protects, or use other controls, until it is repaired and re-tested.</strong></p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title" id="examinations">Thorough examinations</h3>
            @error('files') <p class="field-error">{{ $message }}</p> @enderror
            @error('files.*') <p class="field-error">{{ $message }}</p> @enderror
            @if ($system->examinations->isEmpty())
                <p class="muted">None recorded. It needs one {{ mb_strtolower(\App\Models\LevSystem::EXAM_MONTHS[$system->exam_months] ?? '') }}.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Face velocity</th><th>Examiner</th><th>Findings</th></tr></thead>
                        <tbody>
                            @foreach ($system->examinations as $exam)
                                <tr>
                                    <td class="nowrap">{{ $exam->examined_on->format('j M Y') }}@if ($exam->report_ref) <div class="muted small">{{ $exam->report_ref }}</div>@endif<x-exam-reports type="lev_examination" :id="$exam->id" :files="$reports[(string) $exam->id] ?? collect()" :can-add="$canEdit" /></td>
                                    <td class="nowrap">@if ($exam->passed) <span class="pill pill-pass">Passed</span> @else <span class="pill pill-fail">Failed</span> @endif</td>
                                    <td class="nowrap">{{ $exam->measured_velocity !== null ? number_format($exam->measured_velocity, 2).' m/s' : '' }}</td>
                                    <td>{{ $exam->examiner }}</td>
                                    <td>{{ $exam->findings }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('lev.edit')
            <aside class="ticket-sidebar">
                @if ($system->retired_on === null)
                    <form method="POST" action="{{ route('lev.examinations.store', $system) }}" class="card" enctype="multipart/form-data">
                        @csrf
                        <h3 class="sub-title">Record an examination</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Date</span>
                                <input type="date" name="examined_on" required max="{{ today()->toDateString() }}" value="{{ old('examined_on', today()->toDateString()) }}" @error('examined_on', 'examination') aria-invalid="true" @enderror>
                                @error('examined_on', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Result</span>
                                <select name="result">
                                    <option value="pass" @selected(old('result', 'pass') === 'pass')>Passed</option>
                                    <option value="fail" @selected(old('result') === 'fail')>Failed</option>
                                </select>
                            </label>
                        </div>
                        <label class="field">
                            <span>Examiner</span>
                            <input type="text" name="examiner" maxlength="120" required value="{{ old('examiner') }}" @error('examiner', 'examination') aria-invalid="true" @enderror>
                            @error('examiner', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Face velocity, m/s</span>
                                <input type="number" name="measured_velocity" step="0.01" min="0" max="99.99" value="{{ old('measured_velocity') }}" @error('measured_velocity', 'examination') aria-invalid="true" @enderror>
                                @error('measured_velocity', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Report ref <small class="muted">(optional)</small></span>
                                <input type="text" name="report_ref" maxlength="40" value="{{ old('report_ref') }}">
                            </label>
                        </div>
                        <label class="field">
                            <span>Findings <small class="muted">(needed if it failed)</small></span>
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
                <form method="POST" action="{{ route('lev.update', $system) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('lev._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('lev.retire', $system) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $system->retired_on ? 'Bring back into use' : 'Retire this system' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
