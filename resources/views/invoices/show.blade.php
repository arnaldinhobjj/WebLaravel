@extends('layouts.app')

@section('title', "Invoice {$invoice->number}")

@section('content')
    <a href="{{ route('invoices.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Invoices</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Invoice {{ $invoice->number }}</h2>
            <p class="page-sub">{{ $invoice->supplier->name }} · @include('invoices._status') · {{ \App\Models\PurchaseOrder::money($invoice->amount_cents) }}</p>
        </div>
        <div class="page-head-actions">
            @if ($canEdit)
                <a href="{{ route('invoices.edit', $invoice) }}" class="btn">Edit</a>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card">
                <h3 class="sub-title">Check against the order</h3>
                @if ($problems === [])
                    <p><span class="pill pill-pass">Matches</span> The amount is the same as purchase order #{{ $invoice->purchase_order_id }}, which has been received.</p>
                @else
                    <ul class="plain-list match-problems">
                        @foreach ($problems as $problem)
                            <li><span class="pill pill-fail">Check</span> {{ $problem }}</li>
                        @endforeach
                    </ul>
                @endif
                @if ($invoice->purchaseOrder)
                    <p class="small">
                        @can('purchase_orders.view')
                            <a href="{{ route('purchase-orders.show', $invoice->purchaseOrder) }}">#{{ $invoice->purchaseOrder->id }} {{ $invoice->purchaseOrder->title }}</a>
                        @else
                            Purchase order #{{ $invoice->purchaseOrder->id }}
                        @endcan
                        · {{ \App\Models\PurchaseOrder::money($invoice->purchaseOrder->total_cents) }} · {{ $invoice->purchaseOrder->statusLabel() }}
                    </p>
                @endif
            </div>

            @if ($invoice->status === 'disputed' && $invoice->dispute_reason)
                <div class="card">
                    <h3 class="sub-title">Disputed</h3>
                    <div class="prose">{!! nl2br(e($invoice->dispute_reason)) !!}</div>
                </div>
            @endif

            @if ($invoice->notes)
                <div class="card">
                    <h3 class="sub-title">Notes</h3>
                    <div class="prose">{!! nl2br(e($invoice->notes)) !!}</div>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($invoice->status === 'received' && $invoice->logged_by_id === $me->id && $me->can('invoices.approve'))
                <p class="notice">You logged this invoice, so someone else has to approve it.</p>
            @endif
            @if ($moves !== [])
                <div class="card po-moves">
                    <h3 class="sub-title">Next step</h3>
                    @if (in_array('approve', $moves, true))
                        <form method="POST" action="{{ route('invoices.move', [$invoice, 'approve']) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary" @if ($problems !== []) data-confirm-click="This invoice doesn’t match its order. Approve it anyway?" @endif>Approve for payment</button>
                        </form>
                    @endif
                    @if (in_array('pay', $moves, true))
                        <form method="POST" action="{{ route('invoices.move', [$invoice, 'pay']) }}">
                            @csrf
                            <label class="field">
                                <span>Paid on</span>
                                <input type="date" name="paid_on" value="{{ old('paid_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required>
                            </label>
                            @error('paid_on') <p class="field-error">{{ $message }}</p> @enderror
                            <label class="field">
                                <span>Payment reference <small>(optional)</small></span>
                                <input type="text" name="payment_reference" maxlength="60" value="{{ old('payment_reference') }}">
                            </label>
                            <button type="submit" class="btn btn-primary">Mark as paid</button>
                        </form>
                    @endif
                    @if (in_array('resolve', $moves, true))
                        <form method="POST" action="{{ route('invoices.move', [$invoice, 'resolve']) }}">
                            @csrf
                            <button type="submit" class="btn">Sorted out, back to approval</button>
                        </form>
                    @endif
                    @if (in_array('dispute', $moves, true))
                        <form method="POST" action="{{ route('invoices.move', [$invoice, 'dispute']) }}">
                            @csrf
                            <label class="field">
                                <span>What’s wrong?</span>
                                <textarea name="dispute_reason" rows="3" maxlength="2000" @error('dispute_reason') aria-invalid="true" @enderror>{{ old('dispute_reason') }}</textarea>
                            </label>
                            @error('dispute_reason') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn">Dispute</button>
                        </form>
                    @endif
                </div>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Supplier</dt><dd><a href="{{ route('suppliers.show', $invoice->supplier) }}">{{ $invoice->supplier->name }}</a></dd>
                    <dt>Issued</dt><dd>{{ $invoice->issued_on->format('j M Y') }}</dd>
                    <dt>Due</dt><dd><span @class(['due-badge', 'is-overdue' => $invoice->isOverdue()])>{{ $invoice->due_on->format('j M Y') }}</span></dd>
                    <dt>Logged by</dt><dd>{{ $invoice->loggedBy?->name ?? '—' }}</dd>
                    @if ($invoice->approved_at)
                        <dt>Approved</dt><dd>{{ $invoice->approved_at->format('j M Y') }} by {{ $invoice->approver?->name ?? 'someone' }}</dd>
                    @endif
                    @if ($invoice->paid_on)
                        <dt>Paid</dt><dd>{{ $invoice->paid_on->format('j M Y') }}{{ $invoice->payment_reference ? ' · '.$invoice->payment_reference : '' }}</dd>
                    @endif
                </dl>
            </div>
            @can('invoices.delete')
                <form method="POST" action="{{ route('invoices.destroy', $invoice) }}" data-confirm="Remove invoice {{ $invoice->number }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this invoice</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
