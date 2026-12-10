@extends('layouts.app')

@section('title', 'Records retention')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Records retention</h2>
            <p class="page-sub">How long each kind of record is kept, from when, and how it’s got rid of. Keep records no longer than the schedule says; each line is reviewed every year.</p>
        </div>
        @can('retention.create')
            <a href="{{ route('retention.create') }}" class="btn btn-primary">Add a record type</a>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Record types</span><strong>{{ $ruleCount }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $disposalsDue > 0])><span class="muted">Disposals due</span><strong>{{ $disposalsDue }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $reviewsDue > 0])><span class="muted">Reviews due</span><strong>{{ $reviewsDue }}</strong></div>
    </div>

    <form method="GET" action="{{ route('retention.index') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Area</span>
            <select name="category">
                <option value="">All</option>
                @foreach (\App\Models\RetentionRule::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-sm">Show</button></noscript>
    </form>

    @if ($groups->isEmpty())
        <div class="empty-state"><p><strong>Nothing on the schedule here yet.</strong></p></div>
    @endif

    @foreach ($groups as $key => $rules)
        <h3 class="sub-title">{{ \App\Models\RetentionRule::CATEGORIES[$key] ?? $key }}</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Records</th><th>Keep for</th><th>From</th><th>Then</th><th>Owner</th><th>Next disposal</th></tr></thead>
                <tbody>
                    @foreach ($rules as $rule)
                        <tr>
                            <td class="wide-cell">
                                <a href="{{ route('retention.show', $rule) }}">{{ $rule->record }}</a>
                                @if ($rule->isReviewDue()) <span class="due-badge is-overdue">review due</span> @endif
                                @if ($rule->reason) <div class="muted small">{{ \Illuminate\Support\Str::limit($rule->reason, 90) }}</div> @endif
                            </td>
                            <td class="nowrap">{{ $rule->keepLabel() }}</td>
                            <td>{{ $rule->from_event }}</td>
                            <td>{{ $rule->disposalLabel() }}</td>
                            <td>{{ $rule->owner?->name ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($rule->nextDisposalOn())
                                    <span @class(['due-badge', 'is-overdue' => $rule->isDisposalDue()])>{{ $rule->nextDisposalOn()->format('j M Y') }}</span>
                                @else
                                    <span class="muted">as they fall due</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endforeach
@endsection
