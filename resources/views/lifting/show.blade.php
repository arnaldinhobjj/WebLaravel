@extends('layouts.app')

@section('title', $item->reference)

@section('content')
    <a href="{{ route('lifting.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lifting equipment</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $item->reference }} {{ $item->name }}</h2>
            <p class="page-sub">{{ \App\Models\LiftingEquipment::KINDS[$item->kind] ?? $item->kind }} · safe working load <strong>{{ $item->loadLabel() }}</strong>@if ($item->lifts_people) · lifts people @endif @if ($item->place()) · {{ $item->place() }} @endif · @include('lifting._status')</p>
            @unless ($item->isSafeToUse() || $item->retired_on)
                <p class="field-error"><strong>{{ $item->status() === 'repair_overdue' ? 'Don’t use this: its defects were due to be fixed by '.$item->lastExamination->fix_by->format('j M Y').'. Repair it and have it re-examined.' : 'Don’t use this until it has an in-date thorough examination that says it is safe.' }}</strong></p>
            @endunless
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title" id="examinations">Thorough examinations</h3>
            @error('files') <p class="field-error">{{ $message }}</p> @enderror
            @error('files.*') <p class="field-error">{{ $message }}</p> @enderror
            @if ($item->examinations->isEmpty())
                <p class="muted">None recorded. It needs one before it is first used, then {{ mb_strtolower(\App\Models\LiftingEquipment::EXAM_MONTHS[$item->exam_months] ?? '') }}.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Examiner</th><th>Defects</th></tr></thead>
                        <tbody>
                            @foreach ($item->examinations as $exam)
                                <tr>
                                    <td class="nowrap">{{ $exam->examined_on->format('j M Y') }}@if ($exam->report_ref) <br><span class="muted small">{{ $exam->report_ref }}</span>@endif<x-exam-reports type="lifting_examination" :id="$exam->id" :files="$reports[(string) $exam->id] ?? collect()" :can-add="$canEdit" /></td>
                                    <td class="nowrap"><span @class(['pill', 'pill-pass' => $exam->result === 'pass', 'status-waiting' => $exam->result === 'defects', 'pill-fail' => $exam->result === 'fail'])>{{ \App\Models\LiftingExamination::RESULTS[$exam->result] ?? $exam->result }}</span></td>
                                    <td>{{ $exam->examiner }}</td>
                                    <td>{{ $exam->defects ?? '' }}@if ($exam->fix_by) <br><span class="muted small">Fix by {{ $exam->fix_by->format('j M Y') }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('lifting.edit')
            <aside class="ticket-sidebar">
                @if ($item->retired_on === null)
                    <form method="POST" action="{{ route('lifting.examinations.store', $item) }}" class="card" enctype="multipart/form-data">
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
                        <label class="field">
                            <span>Examiner</span>
                            <input type="text" name="examiner" maxlength="120" required value="{{ old('examiner', $item->lastExamination?->examiner) }}" placeholder="Competent person or company" @error('examiner', 'examination') aria-invalid="true" @enderror>
                            @error('examiner', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Result</span>
                            <select name="result">
                                @foreach (\App\Models\LiftingExamination::RESULTS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('result', 'pass') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Defects <small class="muted">(needed unless safe with none)</small></span>
                            <textarea name="defects" rows="2" maxlength="500" @error('defects', 'examination') aria-invalid="true" @enderror>{{ old('defects') }}</textarea>
                            @error('defects', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Fix by <small class="muted">(for defects)</small></span>
                            <input type="date" name="fix_by" value="{{ old('fix_by') }}" @error('fix_by', 'examination') aria-invalid="true" @enderror>
                            @error('fix_by', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Report <small class="muted">(any document or photo, not a program; optional)</small></span>
                            <input type="file" name="report" @error('report', 'examination') aria-invalid="true" @enderror>
                            @error('report', 'examination') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save examination</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('lifting.update', $item) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('lifting._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('lifting.retire', $item) }}" class="card">
                    @csrf
                    <button type="submit" class="link-btn">{{ $item->retired_on ? 'Bring back into use' : 'Retire this equipment' }}</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
