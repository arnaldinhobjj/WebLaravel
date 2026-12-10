@extends('layouts.app')

@section('title', 'Penalty charges')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Penalty charges</h2>
            <p class="page-sub">
                Parking tickets, fixed penalties and unpaid tolls sent for company vehicles. Pay before the discount ends, or appeal.
                @cannot('penalty_charges.create') You see the ones you were down as driving for. @endcannot
            </p>
        </div>
        @can('penalty_charges.create')
            <div class="page-head-actions">
                <a href="{{ route('penalty-charges.create') }}" class="btn btn-primary">Record a charge</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">To pay</span>
            <strong>{{ $openCount }} · {{ \App\Models\PurchaseOrder::money($toPayCents) }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $discountEnding > 0])>
            <span class="muted">Discount ends within {{ \App\Models\PenaltyCharge::DISCOUNT_WARNING_DAYS }} days</span>
            <strong>{{ $discountEnding }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Paid this year</span>
            <strong>{{ \App\Models\PurchaseOrder::money($paidThisYearCents) }}</strong>
        </div>
    </div>

    <nav class="tabs" aria-label="Penalty charges">
        @foreach (\App\Models\PenaltyCharge::TABS as $key => $label)
            <a href="{{ route('penalty-charges.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($charges->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'open' ? 'Nothing to pay.' : 'No penalty charges here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Issued</th><th>Vehicle</th><th>What for</th><th>Driver</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($charges as $charge)
                        <tr>
                            <td class="nowrap">{{ $charge->issued_on->format('j M Y') }} <div class="muted small">{{ $charge->reference }}</div></td>
                            <td class="nowrap"><span class="registration">{{ $charge->registration }}</span></td>
                            <td class="wide-cell">{{ $charge->offence }} <div class="muted small">{{ \App\Models\PenaltyCharge::KINDS[$charge->kind] }} · {{ $charge->issuer }}@if ($charge->location) · {{ $charge->location }}@endif</div></td>
                            <td>{{ $charge->driver?->name ?? '—' }} @if ($charge->recharged) <div class="muted small">Recharged to driver</div> @endif</td>
                            <td class="nowrap">
                                @if ($charge->status === 'paid')
                                    {{ \App\Models\PurchaseOrder::money((int) $charge->paid_cents) }} <div class="muted small">paid {{ $charge->paid_on?->format('j M') }}</div>
                                @else
                                    {{ \App\Models\PurchaseOrder::money($charge->amountDueCents()) }}
                                    @if ($charge->hasDiscount() && $charge->isOpen())
                                        <div @class(['small', 'due-badge is-overdue' => $charge->discountEndingSoon(), 'muted' => ! $charge->discountEndingSoon()])>discount until {{ $charge->discount_until->format('j M') }}</div>
                                    @elseif ($charge->isOverdue())
                                        <div class="due-badge is-overdue">due {{ $charge->due_on->format('j M') }}</div>
                                    @elseif ($charge->due_on && $charge->isOpen())
                                        <div class="muted small">due {{ $charge->due_on->format('j M') }}</div>
                                    @endif
                                @endif
                            </td>
                            <td><span @class(['pill', 'pill-pass' => $charge->status === 'paid', 'status-closed' => $charge->status === 'cancelled'])>{{ \App\Models\PenaltyCharge::STATUSES[$charge->status] }}</span></td>
                            <td>
                                @can('penalty_charges.edit')
                                    <a href="{{ route('penalty-charges.edit', $charge) }}" class="btn btn-sm">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $charges->links() }}
    @endif
@endsection
