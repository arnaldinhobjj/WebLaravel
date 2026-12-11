@extends('layouts.app')

@section('title', 'Software subscriptions')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Software subscriptions</h2>
            <p class="page-sub">Software paid for by the month or year: what it costs, how many licences are used, and the last day to give notice before it renews.</p>
        </div>
        @can('subscriptions.create')
            <div class="page-head-actions">
                <a href="{{ route('subscriptions.create') }}" class="btn btn-primary">Add a subscription</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">A year</span>
            <strong>{{ \App\Models\PurchaseOrder::money($annualCents) }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">A month</span>
            <strong>{{ \App\Models\PurchaseOrder::money($monthlyCents) }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Renewing in {{ \App\Models\SoftwareSubscription::SOON_DAYS }} days</span>
            <strong>{{ $renewingSoon }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $unusedSeats > 0])>
            <span class="muted">Unused licences</span>
            <strong>{{ $unusedSeats }}</strong>
        </div>
    </div>

    <nav class="tabs" aria-label="Subscriptions">
        @foreach (\App\Http\Controllers\SoftwareSubscriptionController::TABS as $key => $label)
            <a href="{{ route('subscriptions.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($subscriptions->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'active' ? 'No subscriptions yet.' : 'Nothing cancelled.' }}</strong></p></div>
    @else
        @php($edits = auth()->user()->can('subscriptions.edit'))
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Software</th><th>Cost</th><th>Licences</th><th>{{ $tab === 'active' ? 'Renews' : 'Ended' }}</th><th>Looked after by</th>@if ($edits)<th></th>@endif</tr></thead>
                <tbody>
                    @foreach ($subscriptions as $subscription)
                        <tr id="subscription-{{ $subscription->id }}">
                            <td>
                                <strong>{{ $subscription->name }}</strong>
                                <div class="muted small">{{ collect([$subscription->vendor ?? $subscription->supplier?->name, \App\Models\SoftwareSubscription::CATEGORIES[$subscription->category] ?? $subscription->category])->filter()->implode(' · ') }}</div>
                            </td>
                            <td class="nowrap">
                                {{ \App\Models\PurchaseOrder::money($subscription->cost_cents) }} {{ $subscription->billing === 'monthly' ? 'a month' : 'a year' }}
                                @if ($subscription->billing === 'monthly') <div class="muted small">{{ \App\Models\PurchaseOrder::money($subscription->annualCents()) }} a year</div> @endif
                            </td>
                            <td class="nowrap">
                                @if ($subscription->seats_total)
                                    {{ $subscription->seats_used ?? '?' }} of {{ $subscription->seats_total }} used
                                    @if ($subscription->isUnderused()) <div class="due-badge is-due-today">{{ $subscription->unusedSeats() }} unused</div> @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($subscription->isActive())
                                    {{ $subscription->renews_on->format('j M Y') }}
                                    @if ($subscription->isLapsed())
                                        <div class="due-badge is-overdue">renewal not recorded</div>
                                    @elseif ($subscription->auto_renews && $subscription->noticeBy()->gte(today()) && $subscription->renewsSoon())
                                        <div @class(['due-badge', 'is-due-today' => $subscription->noticeBy()->lte(today()->addDays(14))])>notice by {{ $subscription->noticeBy()->format('j M') }}</div>
                                    @elseif (! $subscription->auto_renews)
                                        <div class="muted small">doesn’t renew by itself</div>
                                    @endif
                                @else
                                    {{ $subscription->cancelled_on?->format('j M Y') }}
                                @endif
                            </td>
                            <td>{{ $subscription->owner?->name ?? '—' }}</td>
                            @if ($edits)
                                <td>
                                    <a href="{{ route('subscriptions.edit', $subscription) }}" class="link-btn small">Edit</a>
                                    @if ($subscription->isActive())
                                        <details class="action-done" @if ($errors->{'renew'.$subscription->id}->any()) open @endif>
                                            <summary class="link-btn small">Renewed</summary>
                                            <form method="POST" action="{{ route('subscriptions.renew', $subscription) }}" class="action-done-form rtw-form">
                                                @csrf
                                                <input type="hidden" name="renews_on" value="{{ $subscription->renews_on->toDateString() }}">
                                                <label class="field">
                                                    <span>New price, £ <small class="muted">(if it changed)</small></span>
                                                    <input type="text" name="cost" inputmode="decimal" value="{{ old('cost') }}">
                                                </label>
                                                @foreach ($errors->{'renew'.$subscription->id}->all() as $message) <p class="field-error">{{ $message }}</p> @endforeach
                                                <button type="submit" class="btn btn-sm">Next renewal {{ $subscription->nextRenewal()->format('j M Y') }}</button>
                                            </form>
                                        </details>
                                        <details class="action-done" @if ($errors->{'cancel'.$subscription->id}->any()) open @endif>
                                            <summary class="link-btn small danger">Cancel</summary>
                                            <form method="POST" action="{{ route('subscriptions.cancel', $subscription) }}" class="action-done-form rtw-form">
                                                @csrf
                                                <label class="field">
                                                    <span>Ends on</span>
                                                    <input type="date" name="cancelled_on" required value="{{ old('cancelled_on', $subscription->renews_on->toDateString()) }}">
                                                </label>
                                                @foreach ($errors->{'cancel'.$subscription->id}->all() as $message) <p class="field-error">{{ $message }}</p> @endforeach
                                                <button type="submit" class="btn btn-sm">Cancel it</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
