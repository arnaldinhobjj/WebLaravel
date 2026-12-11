@extends('layouts.app')

@section('title', $plan->title)

@section('content')
    <a href="{{ route('continuity.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Continuity plans</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $plan->title }}</h2>
            <p class="page-sub">Back working within {{ $plan->recoveryLabel() }} · <span @class(['due-badge', 'is-overdue' => $plan->isTestDue()])>test due {{ $plan->testDueOn()->format('j M Y') }}</span></p>
        </div>
        @can('continuity.edit')
            <a href="{{ route('continuity.edit', $plan) }}" class="btn">Edit</a>
        @endcan
    </div>

    @php($records = $plan->mayBeTestedBy(auth()->user()))
    <div @class(['ticket-layout' => $records])>
        <div>
            <dl class="facts card">
                <dt>When it’s used</dt><dd>{!! nl2br(e($plan->scenario)) !!}</dd>
                <dt>Owner</dt><dd>{{ $plan->owner?->name ?? '—' }}</dd>
                <dt>First steps</dt><dd>{!! nl2br(e($plan->first_steps)) !!}</dd>
                @if ($plan->contacts) <dt>Who to call</dt><dd>{!! nl2br(e($plan->contacts)) !!}</dd> @endif
                @if ($plan->fallback) <dt>Carrying on</dt><dd>{!! nl2br(e($plan->fallback)) !!}</dd> @endif
                <dt>Updated</dt><dd>{{ $plan->updated_at->format('j M Y') }}</dd>
            </dl>

            <h3 class="sub-title">Tests</h3>
            @if ($history->isEmpty())
                <div class="empty-state"><p>Never tested.</p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>How</th><th>Result</th><th>What happened</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($history as $test)
                                <tr>
                                    <td class="nowrap">{{ $test->tested_on->format('j M Y') }}</td>
                                    <td>{{ $test->kindLabel() }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-pass' => $test->result === 'passed', 'status-waiting' => $test->result === 'issues', 'pill-fail' => $test->result === 'failed'])>{{ $test->resultLabel() }}</span>
                                        @if ($test->recovered_in_hours !== null) <div @class(['muted small' => ! $test->missedTarget(), 'due-badge is-overdue' => $test->missedTarget()])>back in {{ \App\Models\ContinuityPlan::hoursLabel($test->recovered_in_hours) }}</div> @endif
                                    </td>
                                    <td class="wide-cell">{{ $test->notes }}@if ($test->lessons)<div class="muted small">Change: {{ $test->lessons }}</div>@endif</td>
                                    <td>{{ $test->testedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($records)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('continuity.test', $plan) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a test</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>When</span>
                            <input type="date" name="tested_on" required value="{{ old('tested_on', today()->toDateString()) }}" @error('tested_on', 'test') aria-invalid="true" @enderror>
                            @error('tested_on', 'test') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>How</span>
                            <select name="kind" required>
                                @foreach (\App\Models\ContinuityExercise::KINDS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('kind', 'desk') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Result</span>
                            <select name="result" required>
                                @foreach (\App\Models\ContinuityExercise::RESULTS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('result', 'passed') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Back in (hours) <small class="muted">(optional)</small></span>
                            <input type="number" name="recovered_in_hours" min="0" max="10000" value="{{ old('recovered_in_hours') }}">
                        </label>
                    </div>
                    <label class="field">
                        <span>What was tested and who took part</span>
                        <textarea name="notes" rows="3" maxlength="1000" @error('notes', 'test') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                        @error('notes', 'test') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What has to change <small class="muted">(needed unless it worked)</small></span>
                        <textarea name="lessons" rows="2" maxlength="1000" @error('lessons', 'test') aria-invalid="true" @enderror>{{ old('lessons') }}</textarea>
                        @error('lessons', 'test') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
