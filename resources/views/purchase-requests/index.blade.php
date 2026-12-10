@extends('layouts.app')

@section('title', 'Purchase requests')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Purchase requests</h2>
            <p class="page-sub">Ask for something to be bought. Purchasing turn it into an order or tell you why not, and you’re told either way.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">{{ $manages ? 'Waiting' : 'Yours waiting' }}</span>
            <strong>{{ $waitingCount }}@if ($waitingCents > 0) · {{ \App\Models\PurchaseOrder::money($waitingCents) }}@endif</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $waitingTooLong > 0])>
            <span class="muted">Waiting over {{ \App\Models\PurchaseRequest::WAITING_DAYS }} working days</span>
            <strong>{{ $waitingTooLong }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Ordered this month</span>
            <strong>{{ $orderedThisMonth }}</strong>
        </div>
    </div>

    @php($asks = auth()->user()->can('purchase_requests.create'))
    <div @class(['ticket-layout' => $asks])>
        <div>
            @if (count($tabs) > 1)
                <nav class="tabs" aria-label="Purchase requests">
                    @foreach ($tabs as $key => $label)
                        <a href="{{ route('purchase-requests.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($requests->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'waiting' ? 'Nothing waiting.' : 'No requests here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Number</th><th>What</th><th>Asked by</th><th>About</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($requests as $purchase)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('purchase-requests.show', $purchase) }}">{{ $purchase->number() }}</a></td>
                                    <td class="wide-cell">{{ $purchase->quantity }} × {{ $purchase->item }}@if ($purchase->needed_by) <div class="muted small">Needed by {{ $purchase->needed_by->format('j M') }}</div> @endif</td>
                                    <td>{{ $purchase->requestedBy?->name ?? '—' }}<div class="muted small">{{ $purchase->created_at->format('j M') }}</div></td>
                                    <td class="nowrap">{{ $purchase->estimate_cents !== null ? \App\Models\PurchaseOrder::money($purchase->estimate_cents) : '—' }}</td>
                                    <td>
                                        <span @class(['pill', 'status-waiting' => $purchase->isPending(), 'pill-pass' => $purchase->status === 'ordered', 'pill-fail' => $purchase->status === 'declined', 'status-closed' => $purchase->status === 'withdrawn'])>{{ \App\Models\PurchaseRequest::STATUSES[$purchase->status] }}</span>
                                        @if ($purchase->isWaitingTooLong()) <div class="due-badge is-overdue">waiting</div> @endif
                                        @if ($purchase->purchaseOrder) <div class="muted small">Order #{{ $purchase->purchase_order_id }} · {{ $purchase->purchaseOrder->statusLabel() }}</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $requests->links() }}
            @endif
        </div>

        @if ($asks)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('purchase-requests.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Ask for something</h3>
                    <label class="field">
                        <span>What</span>
                        <input type="text" name="item" required maxlength="200" value="{{ old('item') }}" @error('item') aria-invalid="true" @enderror>
                        @error('item') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>How many</span>
                            <input type="number" name="quantity" required min="1" max="100000" value="{{ old('quantity', 1) }}" @error('quantity') aria-invalid="true" @enderror>
                            @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Rough cost, £ <small class="muted">(optional)</small></span>
                            <input type="text" name="estimate" inputmode="decimal" value="{{ old('estimate') }}" @error('estimate') aria-invalid="true" @enderror>
                            @error('estimate') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Needed by <small class="muted">(optional)</small></span>
                        <input type="date" name="needed_by" min="{{ today()->toDateString() }}" value="{{ old('needed_by') }}" @error('needed_by') aria-invalid="true" @enderror>
                        @error('needed_by') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What it’s for</span>
                        <textarea name="reason" rows="3" required maxlength="500" @error('reason') aria-invalid="true" @enderror>{{ old('reason') }}</textarea>
                        @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Link to it <small class="muted">(optional)</small></span>
                        <input type="url" name="link" maxlength="500" placeholder="https://" value="{{ old('link') }}" @error('link') aria-invalid="true" @enderror>
                        @error('link') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @if ($suppliers->isNotEmpty())
                        <label class="field">
                            <span>Supplier we use <small class="muted">(if you know)</small></span>
                            <select name="supplier_id" @error('supplier_id') aria-invalid="true" @enderror>
                                <option value="">—</option>
                                @foreach ($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected((string) old('supplier_id') === (string) $supplier->id)>{{ $supplier->name }}</option>
                                @endforeach
                            </select>
                            @error('supplier_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    @endif
                    <button type="submit" class="btn btn-primary">Send to purchasing</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
