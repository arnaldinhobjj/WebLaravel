@extends('layouts.app')

@section('title', $requirement->title)

@section('content')
    <a href="{{ route('legal.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Legal register</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $requirement->title }}</h2>
            <p class="page-sub">{{ $requirement->areaLabel() }} · <span @class(['due-badge', 'is-overdue' => $requirement->isEvaluationDue()])>evaluation due {{ $requirement->evaluationDueOn()->format('j M Y') }}</span></p>
        </div>
        @can('legal.edit')
            <a href="{{ route('legal.edit', $requirement) }}" class="btn">Edit</a>
        @endcan
    </div>

    @php($evaluates = $requirement->mayBeEvaluatedBy(auth()->user()))
    <div @class(['ticket-layout' => $evaluates])>
        <div>
            <dl class="facts card">
                <dt>How it applies</dt><dd>{!! nl2br(e($requirement->applies_how)) !!}</dd>
                <dt>Owner</dt><dd>{{ $requirement->owner?->name ?? '—' }}</dd>
                <dt>Evaluated</dt><dd>Every {{ \App\Models\RetentionRule::periodLabel($requirement->evaluate_every_months) }}</dd>
            </dl>

            <h3 class="sub-title">Evaluations</h3>
            @if ($evaluations->isEmpty())
                <div class="empty-state"><p>Not evaluated yet.</p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>Result</th><th>Notes</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($evaluations as $evaluation)
                                <tr>
                                    <td class="nowrap">{{ $evaluation->evaluated_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $evaluation->result === 'compliant', 'status-waiting' => $evaluation->result === 'partly', 'pill-fail' => $evaluation->result === 'not'])>{{ $evaluation->resultLabel() }}</span></td>
                                    <td class="wide-cell">{{ $evaluation->note ?? '—' }}</td>
                                    <td>{{ $evaluation->evaluatedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($evaluates)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('legal.evaluate', $requirement) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record an evaluation</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>When</span>
                            <input type="date" name="evaluated_on" required value="{{ old('evaluated_on', today()->toDateString()) }}" @error('evaluated_on', 'evaluate') aria-invalid="true" @enderror>
                            @error('evaluated_on', 'evaluate') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Result</span>
                            <select name="result" required>
                                @foreach (\App\Models\LegalEvaluation::RESULTS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('result', 'compliant') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Evidence and notes <small class="muted">(needed when not fully compliant)</small></span>
                        <textarea name="note" rows="3" maxlength="1000" @error('note', 'evaluate') aria-invalid="true" @enderror>{{ old('note') }}</textarea>
                        @error('note', 'evaluate') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
