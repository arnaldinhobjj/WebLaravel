@extends('layouts.app')

@section('title', 'Continuity plans')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Continuity plans</h2>
            <p class="page-sub">What to do when something big goes wrong (losing a building, the IT systems, power or a key supplier), how quickly we need to be working again, and when each plan was last tested.</p>
        </div>
        @can('continuity.create')
            <a href="{{ route('continuity.create') }}" class="btn btn-primary">Write a plan</a>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Plans</span><strong>{{ $plans->count() }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $testsDue > 0])><span class="muted">Tests due</span><strong>{{ $testsDue }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $withIssues > 0])><span class="muted">Last test had issues</span><strong>{{ $withIssues }}</strong></div>
    </div>

    @if ($plans->isEmpty())
        <div class="empty-state"><p><strong>No plans yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Plan</th><th>Owner</th><th>Back within</th><th>Last test</th><th>Next test</th></tr></thead>
                <tbody>
                    @foreach ($plans as $plan)
                        <tr>
                            <td class="wide-cell"><a href="{{ route('continuity.show', $plan) }}">{{ $plan->title }}</a><div class="muted small">{{ \Illuminate\Support\Str::limit($plan->scenario, 110) }}</div></td>
                            <td>{{ $plan->owner?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $plan->recoveryLabel() }}</td>
                            <td class="nowrap">
                                @if ($plan->latestExercise)
                                    <span @class(['pill', 'pill-pass' => $plan->latestExercise->result === 'passed', 'status-waiting' => $plan->latestExercise->result === 'issues', 'pill-fail' => $plan->latestExercise->result === 'failed'])>{{ $plan->latestExercise->resultLabel() }}</span>
                                    <div class="muted small">{{ $plan->latestExercise->kindLabel() }}, {{ $plan->latestExercise->tested_on->format('j M Y') }}</div>
                                @else
                                    <span class="muted">Never</span>
                                @endif
                            </td>
                            <td class="nowrap"><span @class(['due-badge', 'is-overdue' => $plan->isTestDue()])>{{ $plan->testDueOn()->format('j M Y') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
