@extends('layouts.app')

@section('title', $audit->title)

@section('content')
    <a href="{{ route('audits.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Internal audits</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $audit->title }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $audit->isPlanned(), 'pill-pass' => $audit->status === 'done', 'status-closed' => $audit->status === 'cancelled'])>{{ $audit->statusLabel() }}</span>
                @if ($audit->isPlanned()) <span @class(['due-badge', 'is-overdue' => $audit->isLate()])>{{ $audit->planned_on->format('D j M Y') }}</span> @endif
            </p>
        </div>
        @if ($audit->isPlanned())
            @can('audits.edit')
                <form method="POST" action="{{ route('audits.cancel', $audit) }}">
                    @csrf
                    <button type="submit" class="link-btn small danger" data-confirm="Cancel this audit?">Cancel the audit</button>
                </form>
            @endcan
        @endif
    </div>

    @php($edits = auth()->user()->can('audits.edit') && $audit->status !== 'cancelled')
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                @if ($audit->standard) <dt>Against</dt><dd>{{ $audit->standard }}</dd> @endif
                @if ($audit->scope) <dt>Scope</dt><dd>{!! nl2br(e($audit->scope)) !!}</dd> @endif
                <dt>Lead auditor</dt><dd>{{ $audit->leadAuditor?->name ?? '—' }}</dd>
                <dt>Planned for</dt><dd>{{ $audit->planned_on->format('D j M Y') }}</dd>
                @if ($audit->done_on) <dt>Done</dt><dd>{{ $audit->done_on->format('D j M Y') }}</dd> @endif
                @if ($audit->summary) <dt>Summary</dt><dd>{!! nl2br(e($audit->summary)) !!}</dd> @endif
            </dl>

            <h3 class="sub-title">Findings</h3>
            @if ($findings->isEmpty())
                <div class="empty-state"><p>{{ $audit->isPlanned() ? 'Findings are added once the audit is under way.' : 'Nothing found.' }}</p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Finding</th><th>Owner</th><th>Put right by</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($findings as $finding)
                                <tr>
                                    <td class="wide-cell">{!! nl2br(e($finding->description)) !!}<div class="muted small">{{ $finding->kindLabel() }}</div>@if ($finding->closure_note)<div class="muted small">Closed: {{ $finding->closure_note }}</div>@endif</td>
                                    <td>{{ $finding->owner?->name ?? '—' }}</td>
                                    <td class="nowrap">@if ($finding->due_on)<span @class(['due-badge', 'is-overdue' => $finding->isOverdue()])>{{ $finding->due_on->format('j M Y') }}</span>@else<span class="muted">—</span>@endif</td>
                                    <td>
                                        @if ($finding->isOpen())
                                            <span class="pill status-waiting">Open</span>
                                            @if ($finding->mayBeClosedBy(auth()->user()))
                                                <details class="action-done" @if ($errors->{'close'.$finding->id}->any()) open @endif>
                                                    <summary class="link-btn small">Close</summary>
                                                    <form method="POST" action="{{ route('audits.findings.close', [$audit, $finding]) }}" class="action-done-form rtw-form">
                                                        @csrf
                                                        <label class="field">
                                                            <span>What was done</span>
                                                            <input type="text" name="closure_note" required maxlength="500" @error('closure_note', 'close'.$finding->id) aria-invalid="true" @enderror>
                                                            @error('closure_note', 'close'.$finding->id) <p class="field-error">{{ $message }}</p> @enderror
                                                        </label>
                                                        <button type="submit" class="btn btn-sm">Close it</button>
                                                    </form>
                                                </details>
                                            @endif
                                        @else
                                            <span class="pill pill-pass">Closed</span><div class="muted small">{{ $finding->closed_on->format('j M Y') }}@if ($finding->closedBy) by {{ $finding->closedBy->name }}@endif</div>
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
                @if ($audit->isPlanned())
                    <form method="POST" action="{{ route('audits.complete', $audit) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record the audit</h3>
                        <label class="field">
                            <span>Done on</span>
                            <input type="date" name="done_on" required value="{{ old('done_on', today()->toDateString()) }}" @error('done_on', 'complete') aria-invalid="true" @enderror>
                            @error('done_on', 'complete') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Summary</span>
                            <textarea name="summary" rows="4" maxlength="2000" @error('summary', 'complete') aria-invalid="true" @enderror>{{ old('summary') }}</textarea>
                            @error('summary', 'complete') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('audits.findings.store', $audit) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a finding</h3>
                    <label class="field">
                        <span>Kind</span>
                        <select name="kind" required>
                            @foreach (\App\Models\AuditFinding::KINDS as $key => $label)
                                <option value="{{ $key }}" @selected(old('kind', 'minor') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>What was found</span>
                        <textarea name="description" rows="3" required maxlength="1000" @error('description', 'finding') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description', 'finding') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Owner</span>
                            <select name="owner_id" @error('owner_id', 'finding') aria-invalid="true" @enderror>
                                <option value="">—</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('owner_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            @error('owner_id', 'finding') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Put right by</span>
                            <input type="date" name="due_on" value="{{ old('due_on') }}" @error('due_on', 'finding') aria-invalid="true" @enderror>
                            @error('due_on', 'finding') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <button type="submit" class="btn btn-sm">Add</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
