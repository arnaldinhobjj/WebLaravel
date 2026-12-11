@extends('layouts.app')

@section('title', 'Internal audits')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Internal audits</h2>
            <p class="page-sub">The audit programme: what’s being audited and when, what each audit found, and whether the findings have been put right. Nonconformities need an owner and a date; whoever owns a finding closes it once it’s fixed.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Audits this year</span><strong>{{ $doneThisYear }} of {{ $plannedThisYear }} done</strong></div>
        <div class="card stat-card"><span class="muted">Open findings</span><strong>{{ $openFindings }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $overdueFindings > 0])><span class="muted">Overdue findings</span><strong>{{ $overdueFindings }}</strong></div>
    </div>

    @php($plans = auth()->user()->can('audits.create'))
    <div @class(['ticket-layout' => $plans])>
        <div>
            <nav class="tabs" aria-label="Audits">
                @foreach (\App\Models\Audit::TABS as $key => $label)
                    <a href="{{ route('audits.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            @if ($tab === 'findings')
                @if ($findings->isEmpty())
                    <div class="empty-state"><p><strong>No open findings.</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Finding</th><th>Audit</th><th>Owner</th><th>Put right by</th></tr></thead>
                            <tbody>
                                @foreach ($findings as $finding)
                                    <tr>
                                        <td class="wide-cell">{{ \Illuminate\Support\Str::limit($finding->description, 120) }}<div class="muted small">{{ $finding->kindLabel() }}</div></td>
                                        <td><a href="{{ route('audits.show', $finding->audit) }}">{{ $finding->audit->title }}</a></td>
                                        <td>{{ $finding->owner?->name ?? '—' }}</td>
                                        <td class="nowrap">@if ($finding->due_on)<span @class(['due-badge', 'is-overdue' => $finding->isOverdue()])>{{ $finding->due_on->format('j M Y') }}</span>@else<span class="muted">—</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @elseif ($audits->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'planned' ? 'No audits planned.' : 'No audits recorded yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Audit</th><th>Lead auditor</th><th>{{ $tab === 'planned' ? 'Planned for' : 'Done' }}</th>@if ($tab === 'done')<th class="num">Findings</th>@endif</tr></thead>
                        <tbody>
                            @foreach ($audits as $audit)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('audits.show', $audit) }}">{{ $audit->title }}</a>@if ($audit->standard)<div class="muted small">{{ $audit->standard }}</div>@endif</td>
                                    <td>{{ $audit->leadAuditor?->name ?? '—' }}</td>
                                    <td class="nowrap">
                                        @if ($tab === 'planned')
                                            <span @class(['due-badge', 'is-overdue' => $audit->isLate()])>{{ $audit->planned_on->format('j M Y') }}</span>
                                        @else
                                            {{ $audit->done_on?->format('j M Y') }}
                                        @endif
                                    </td>
                                    @if ($tab === 'done')
                                        <td class="num">{{ $audit->findings_count }}@if ($audit->open_findings_count > 0) <span class="muted small">({{ $audit->open_findings_count }} open)</span>@endif</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($plans)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('audits.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Plan an audit</h3>
                    <label class="field">
                        <span>What’s being audited</span>
                        <input type="text" name="title" required maxlength="150" value="{{ old('title') }}" @error('title') aria-invalid="true" @enderror>
                        @error('title') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Against <small class="muted">(standard or procedure, optional)</small></span>
                        <input type="text" name="standard" maxlength="100" placeholder="e.g. ISO 9001 clause 8.4" value="{{ old('standard') }}">
                    </label>
                    <label class="field">
                        <span>Scope <small class="muted">(optional)</small></span>
                        <textarea name="scope" rows="2" maxlength="1000">{{ old('scope') }}</textarea>
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>When</span>
                            <input type="date" name="planned_on" required value="{{ old('planned_on') }}" @error('planned_on') aria-invalid="true" @enderror>
                            @error('planned_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Lead auditor</span>
                            <select name="lead_auditor_id">
                                <option value="">—</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('lead_auditor_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">Plan it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
