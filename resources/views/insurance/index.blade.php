@extends('layouts.app')

@section('title', 'Insurance')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Insurance</h2>
            <p class="page-sub">Each policy’s cover, premium and renewal date, and the claims made on it until they’re settled.</p>
        </div>
        @can('insurance.create')
            <div class="page-head-actions">
                <a href="{{ route('insurance.create') }}" class="btn btn-primary">Add a policy</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">Premiums this year</span>
            <strong>{{ \App\Models\PurchaseOrder::money($premiumCents) }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $renewingSoon > 0])>
            <span class="muted">Renewing in {{ \App\Models\InsurancePolicy::RENEWING_DAYS }} days</span>
            <strong>{{ $renewingSoon }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Open claims</span>
            <strong>{{ $claims->count() }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Paid out this year</span>
            <strong>{{ \App\Models\PurchaseOrder::money($settledThisYearCents) }}</strong>
        </div>
    </div>

    <h3 class="sub-title">Policies in force</h3>
    @if ($current->isEmpty())
        <div class="empty-state"><p><strong>No policies in force.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Cover</th><th>Policy</th><th>Premium</th><th>Renews</th><th>Looked after by</th></tr></thead>
                <tbody>
                    @foreach ($current as $policy)
                        <tr>
                            <td><a href="{{ route('insurance.show', $policy) }}"><strong>{{ \App\Models\InsurancePolicy::KINDS[$policy->kind] ?? $policy->kind }}</strong></a><div class="muted small">{{ $policy->insurer }}@if ($policy->broker) via {{ $policy->broker }}@endif</div></td>
                            <td class="nowrap">{{ $policy->policy_number }}@if ($policy->open_claims_count > 0) <div class="muted small">{{ $policy->open_claims_count }} open {{ str('claim')->plural($policy->open_claims_count) }}</div> @endif</td>
                            <td class="nowrap">{{ \App\Models\PurchaseOrder::money($policy->premium_cents) }}</td>
                            <td class="nowrap">{{ $policy->ends_on->format('j M Y') }}@if ($policy->renewsSoon()) <div @class(['due-badge', 'is-overdue' => $policy->ends_on->lte(today()->addDays(14)), 'is-due-today' => $policy->ends_on->gt(today()->addDays(14))])>in {{ (int) today()->diffInDays($policy->ends_on) }} {{ str('day')->plural((int) today()->diffInDays($policy->ends_on)) }}</div> @endif</td>
                            <td>{{ $policy->owner?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($claims->isNotEmpty())
        <h3 class="sub-title">Open claims</h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Incident</th><th>Policy</th><th>What happened</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($claims as $claim)
                        <tr>
                            <td class="nowrap">{{ $claim->incident_on->format('j M Y') }}</td>
                            <td><a href="{{ route('insurance.show', $claim->insurance_policy_id) }}#claim-{{ $claim->id }}">{{ \App\Models\InsurancePolicy::KINDS[$claim->policy->kind] ?? $claim->policy->kind }}</a></td>
                            <td class="wide-cell">{{ \Illuminate\Support\Str::limit($claim->description, 120) }}</td>
                            <td>
                                <span @class(['pill', 'status-waiting' => $claim->status === 'submitted'])>{{ \App\Models\InsuranceClaim::STATUSES[$claim->status] }}</span>
                                @if ($claim->needsChasing()) <div class="due-badge is-overdue">chase</div> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($expired->isNotEmpty())
        <details class="card">
            <summary>Ended policies ({{ $expired->count() }})</summary>
            <ul class="plain-list">
                @foreach ($expired as $policy)
                    <li><a href="{{ route('insurance.show', $policy) }}">{{ $policy->label() }}</a> · {{ $policy->policy_number }} · ended {{ $policy->ends_on->format('j M Y') }}</li>
                @endforeach
            </ul>
        </details>
    @endif
@endsection
