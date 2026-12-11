@extends('layouts.app')

@section('title', 'Fire risk assessments')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fire risk assessments</h2>
            <p class="page-sub">Every building needs a current fire risk assessment, reviewed at least every year and whenever something changes. The newest assessment for a building is the one in force; its actions are tracked until done.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $missing > 0])><span class="muted">Buildings with no assessment</span><strong>{{ $missing }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $reviewsLate > 0])><span class="muted">Reviews overdue</span><strong>{{ $reviewsLate }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $actionsLate > 0])><span class="muted">Actions overdue</span><strong>{{ $actionsLate }}</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($buildings->isEmpty())
                <div class="empty-state"><p><strong>Add your buildings first.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Building</th><th>Assessed</th><th>Risk</th><th>Review</th><th>Open actions</th></tr></thead>
                        <tbody>
                            @foreach ($buildings as $building)
                                @php $assessment = $current->get($building->id); @endphp
                                <tr>
                                    <td>@if ($assessment) <a href="{{ route('fire-risk.show', $assessment) }}">{{ $building->name }}</a> @else {{ $building->name }} @endif</td>
                                    @if ($assessment)
                                        <td class="nowrap">{{ $assessment->assessed_on->format('j M Y') }}</td>
                                        <td class="nowrap">@include('fire-risk._risk', ['level' => $assessment->risk_level])</td>
                                        <td class="nowrap">@include('fire-risk._review')</td>
                                        <td class="nowrap">
                                            {{ $assessment->outstandingActions()->count() }}
                                            @if ($assessment->overdueActionCount() > 0) <span class="due-badge is-overdue">{{ $assessment->overdueActionCount() }} overdue</span> @endif
                                        </td>
                                    @else
                                        <td colspan="4"><span class="due-badge is-overdue">No assessment</span></td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('fire_safety.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fire-risk.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record an assessment</h3>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id" required @error('building_id', 'assessment') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                        @error('building_id', 'assessment') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Assessed on</span>
                            <input type="date" name="assessed_on" required max="{{ today()->toDateString() }}" value="{{ old('assessed_on', today()->toDateString()) }}" @error('assessed_on', 'assessment') aria-invalid="true" @enderror>
                            @error('assessed_on', 'assessment') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Overall risk</span>
                            <select name="risk_level">
                                @foreach (\App\Models\FireRiskAssessment::RISK_LEVELS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('risk_level', 'tolerable') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Assessor</span>
                        <input type="text" name="assessor" maxlength="120" required value="{{ old('assessor') }}" placeholder="Name and company" @error('assessor', 'assessment') aria-invalid="true" @enderror>
                        @error('assessor', 'assessment') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Review</span>
                        <select name="review_months">
                            @foreach (\App\Models\FireRiskAssessment::REVIEW_MONTHS as $months => $label)
                                <option value="{{ $months }}" @selected((int) old('review_months', 12) === $months)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Summary <small class="muted">(optional)</small></span>
                        <textarea name="summary" rows="3" maxlength="1000">{{ old('summary') }}</textarea>
                    </label>
                    <button type="submit" class="btn btn-primary">Record</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
