@extends('layouts.app')

@section('title', $purchase->number())

@section('content')
    <a href="{{ route('purchase-requests.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Purchase requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $purchase->number() }} · {{ $purchase->item }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $purchase->isPending(), 'pill-pass' => $purchase->status === 'ordered', 'pill-fail' => $purchase->status === 'declined', 'status-closed' => $purchase->status === 'withdrawn'])>{{ \App\Models\PurchaseRequest::STATUSES[$purchase->status] }}</span>
                @if ($purchase->isWaitingTooLong()) <span class="due-badge is-overdue">waiting over {{ \App\Models\PurchaseRequest::WAITING_DAYS }} working days</span> @endif
            </p>
        </div>
    </div>

    @php($manages = auth()->user()->can('purchase_requests.manage'))
    @php($orders = $manages && auth()->user()->can('purchase_orders.create'))
    @php($mine = $purchase->requested_by_id === auth()->id())
    <div @class(['ticket-layout' => $purchase->isPending() && ($manages || $mine)])>
        <div>
            <dl class="facts card">
                <dt>What</dt><dd>{{ $purchase->quantity }} × {{ $purchase->item }}</dd>
                <dt>Asked by</dt><dd>{{ $purchase->requestedBy?->name ?? '—' }}, {{ $purchase->created_at->format('j M Y') }}</dd>
                @if ($purchase->estimate_cents !== null) <dt>Rough cost</dt><dd>{{ \App\Models\PurchaseOrder::money($purchase->estimate_cents) }}</dd> @endif
                @if ($purchase->needed_by) <dt>Needed by</dt><dd>{{ $purchase->needed_by->format('D j M Y') }}</dd> @endif
                <dt>For</dt><dd>{!! nl2br(e($purchase->reason)) !!}</dd>
                @if ($purchase->link) <dt>Link</dt><dd><a href="{{ $purchase->link }}" rel="noopener noreferrer nofollow" target="_blank">{{ \Illuminate\Support\Str::limit($purchase->link, 70) }}</a></dd> @endif
                @if ($purchase->supplier) <dt>Supplier</dt><dd>@can('suppliers.view')<a href="{{ route('suppliers.show', $purchase->supplier) }}">{{ $purchase->supplier->name }}</a>@else{{ $purchase->supplier->name }}@endcan</dd> @endif
                @unless ($purchase->isPending())
                    <dt>{{ \App\Models\PurchaseRequest::STATUSES[$purchase->status] }}</dt>
                    <dd>{{ $purchase->decided_at?->format('j M Y') }}@if ($purchase->decidedBy && $purchase->status !== 'withdrawn') by {{ $purchase->decidedBy->name }}@endif</dd>
                @endunless
                @if ($purchase->decision_note) <dt>Why</dt><dd>{{ $purchase->decision_note }}</dd> @endif
                @if ($purchase->purchaseOrder)
                    <dt>Order</dt>
                    <dd>@can('purchase_orders.view')<a href="{{ route('purchase-orders.show', $purchase->purchaseOrder) }}">#{{ $purchase->purchase_order_id }}</a>@else#{{ $purchase->purchase_order_id }}@endcan · {{ $purchase->purchaseOrder->statusLabel() }}</dd>
                @endif
            </dl>
        </div>

        @if ($purchase->isPending() && ($manages || $mine))
            <aside class="ticket-sidebar">
                @if ($orders)
                    <form method="POST" action="{{ route('purchase-requests.order', $purchase) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Order it</h3>
                        <p class="muted small">Saves a draft purchase order to check and submit.</p>
                        <label class="field">
                            <span>From</span>
                            <select name="supplier_id" required @error('supplier_id', 'order') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id', $purchase->supplier_id) === (string) $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id', 'order') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>How many</span>
                                <input type="number" name="quantity" required min="1" max="100000" value="{{ old('quantity', $purchase->quantity) }}" @error('quantity', 'order') aria-invalid="true" @enderror>
                                @error('quantity', 'order') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Price each, £</span>
                                <input type="text" name="unit_price" required inputmode="decimal" value="{{ old('unit_price', $purchase->estimate_cents !== null ? number_format($purchase->estimate_cents / $purchase->quantity / 100, 2, '.', '') : '') }}" @error('unit_price', 'order') aria-invalid="true" @enderror>
                                @error('unit_price', 'order') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <button type="submit" class="btn btn-primary">Raise a draft order</button>
                    </form>
                @endif
                @if ($manages)
                    <form method="POST" action="{{ route('purchase-requests.decline', $purchase) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Decline it</h3>
                        <label class="field">
                            <span>Why</span>
                            <textarea name="decision_note" rows="2" required maxlength="300" @error('decision_note', 'decline') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                            @error('decision_note', 'decline') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn">Decline</button>
                    </form>
                @endif
                @if ($mine)
                    <form method="POST" action="{{ route('purchase-requests.withdraw', $purchase) }}" class="card" data-confirm="Withdraw {{ $purchase->number() }}?">
                        @csrf
                        <button type="submit" class="link-btn danger">I don’t need it any more</button>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
