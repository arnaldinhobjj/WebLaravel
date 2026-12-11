@extends('layouts.app')

@section('title', 'Legal register')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Legal register</h2>
            <p class="page-sub">The laws and regulations that apply to us, how they apply, who keeps an eye on each, and whether we complied when it was last checked.</p>
        </div>
        @can('legal.create')
            <a href="{{ route('legal.create') }}" class="btn btn-primary">Add a requirement</a>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Requirements</span><strong>{{ $count }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $fallingShort > 0])><span class="muted">Not fully compliant</span><strong>{{ $fallingShort }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $due > 0])><span class="muted">Evaluations due</span><strong>{{ $due }}</strong></div>
    </div>

    <form method="GET" action="{{ route('legal.index') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Area</span>
            <select name="area">
                <option value="">All</option>
                @foreach (\App\Models\LegalRequirement::AREAS as $key => $label)
                    <option value="{{ $key }}" @selected($area === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    @if ($requirements->isEmpty())
        <div class="empty-state"><p><strong>Nothing on the register here yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Requirement</th><th>Area</th><th>Owner</th><th>Last evaluation</th><th>Next due</th></tr></thead>
                <tbody>
                    @foreach ($requirements as $requirement)
                        <tr>
                            <td class="wide-cell"><a href="{{ route('legal.show', $requirement) }}">{{ $requirement->title }}</a><div class="muted small">{{ \Illuminate\Support\Str::limit($requirement->applies_how, 110) }}</div></td>
                            <td>{{ $requirement->areaLabel() }}</td>
                            <td>{{ $requirement->owner?->name ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($requirement->latestEvaluation)
                                    <span @class(['pill', 'pill-pass' => $requirement->latestEvaluation->result === 'compliant', 'status-waiting' => $requirement->latestEvaluation->result === 'partly', 'pill-fail' => $requirement->latestEvaluation->result === 'not'])>{{ $requirement->latestEvaluation->resultLabel() }}</span>
                                    <div class="muted small">{{ $requirement->latestEvaluation->evaluated_on->format('j M Y') }}</div>
                                @else
                                    <span class="muted">Never</span>
                                @endif
                            </td>
                            <td class="nowrap"><span @class(['due-badge', 'is-overdue' => $requirement->isEvaluationDue()])>{{ $requirement->evaluationDueOn()->format('j M Y') }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
