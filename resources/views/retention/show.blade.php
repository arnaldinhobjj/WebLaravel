@extends('layouts.app')

@section('title', $rule->record)

@section('content')
    <a href="{{ route('retention.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Records retention</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $rule->record }}</h2>
            <p class="page-sub">{{ $rule->categoryLabel() }}@if ($rule->isReviewDue()) <span class="due-badge is-overdue">review due</span>@endif</p>
        </div>
        @can('retention.edit')
            <div class="form-actions">
                <form method="POST" action="{{ route('retention.review', $rule) }}">
                    @csrf
                    <button type="submit" class="btn">Reviewed: still right</button>
                </form>
                <a href="{{ route('retention.edit', $rule) }}" class="btn">Edit</a>
            </div>
        @endcan
    </div>

    @php($records = $rule->mayRecordDisposalsBy(auth()->user()))
    <div @class(['ticket-layout' => $records])>
        <div>
            <dl class="facts card">
                <dt>Keep for</dt><dd>{{ $rule->keepLabel() }} from {{ $rule->from_event }}</dd>
                @if ($rule->reason) <dt>Why</dt><dd>{!! nl2br(e($rule->reason)) !!}</dd> @endif
                <dt>Then</dt><dd>{{ $rule->disposalLabel() }}</dd>
                <dt>Disposal runs</dt><dd>{{ $rule->dispose_every_months ? 'Every '.\App\Models\RetentionRule::periodLabel($rule->dispose_every_months).($rule->nextDisposalOn() ? ', next by '.$rule->nextDisposalOn()->format('j M Y') : '') : 'As records fall due' }}</dd>
                <dt>Owner</dt><dd>{{ $rule->owner?->name ?? '—' }}</dd>
                <dt>Last reviewed</dt><dd>{{ $rule->last_reviewed_on?->format('j M Y') ?? 'Never' }} · next by {{ $rule->reviewDueOn()->format('j M Y') }}</dd>
            </dl>

            <h3 class="sub-title">Disposals</h3>
            @if ($disposals->isEmpty())
                <div class="empty-state"><p>Nothing disposed of under this line yet.</p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>What</th><th>How</th><th>By</th><th>Witness</th></tr></thead>
                        <tbody>
                            @foreach ($disposals as $disposal)
                                <tr>
                                    <td class="nowrap">{{ $disposal->disposed_on->format('j M Y') }}</td>
                                    <td class="wide-cell">{{ $disposal->what }}@if ($disposal->certificate_reference) <div class="muted small">Certificate {{ $disposal->certificate_reference }}</div>@endif</td>
                                    <td>{{ $disposal->methodLabel() }}</td>
                                    <td>{{ $disposal->disposedBy?->name ?? '—' }}</td>
                                    <td>{{ $disposal->witnessedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($records)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('retention.dispose', $rule) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a disposal</h3>
                    <label class="field">
                        <span>What</span>
                        <input type="text" name="what" required maxlength="300" value="{{ old('what') }}" @error('what', 'dispose') aria-invalid="true" @enderror>
                        @error('what', 'dispose') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>When</span>
                            <input type="date" name="disposed_on" required value="{{ old('disposed_on', today()->toDateString()) }}" @error('disposed_on', 'dispose') aria-invalid="true" @enderror>
                            @error('disposed_on', 'dispose') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>How</span>
                            <select name="method" required>
                                @foreach (\App\Models\RetentionRule::DISPOSALS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('method', $rule->disposal) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Certificate <small class="muted">(e.g. from the shredding company)</small></span>
                        <input type="text" name="certificate_reference" maxlength="60" value="{{ old('certificate_reference') }}">
                    </label>
                    <label class="field">
                        <span>Witness <small class="muted">(optional)</small></span>
                        <select name="witnessed_by_id" @error('witnessed_by_id', 'dispose') aria-invalid="true" @enderror>
                            <option value="">—</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('witnessed_by_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('witnessed_by_id', 'dispose') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Record it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
