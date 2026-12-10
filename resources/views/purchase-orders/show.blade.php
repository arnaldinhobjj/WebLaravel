@extends('layouts.app')

@section('title', "Purchase order #{$order->id}")

@php
    $buttons = [
        'submit' => ['label' => 'Submit for approval', 'class' => 'btn btn-primary'],
        'approve' => ['label' => 'Approve', 'class' => 'btn btn-primary'],
        'reject' => ['label' => 'Reject', 'class' => 'btn'],
        'receive' => ['label' => 'Mark as received', 'class' => 'btn btn-primary'],
        'reopen' => ['label' => 'Back to draft', 'class' => 'btn'],
        'cancel' => ['label' => 'Cancel the order', 'class' => 'link-btn danger', 'confirm' => 'Cancel this purchase order? It can’t be reopened.'],
    ];
@endphp

@section('content')
    <a href="{{ route('purchase-orders.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Purchase orders</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">#{{ $order->id }} {{ $order->title }}</h2>
            <p class="page-sub">{{ $order->supplier->name }} · @include('purchase-orders._status') · {{ \App\Models\PurchaseOrder::money($order->total_cents) }}</p>
        </div>
        <div class="page-head-actions">
            @if (in_array($order->status, ['approved', 'received'], true))
                @can('invoices.create')
                    <a href="{{ route('invoices.create', ['purchase_order' => $order->id]) }}" class="btn"><x-icon name="receipt" :size="16" /> Log invoice</a>
                @endcan
            @endif
            @if ($order->status === 'approved')
                @can('shipments.create')
                    <a href="{{ route('shipments.create', ['purchase_order' => $order->id]) }}" class="btn"><x-icon name="truck" :size="16" /> Expected delivery</a>
                @endcan
            @endif
            @if ($order->status === 'received' && $order->rating === null)
                @can('suppliers.rate')
                    <a href="{{ route('suppliers.show', ['supplier' => $order->supplier, 'order' => $order->id]) }}#rate" class="btn"><x-icon name="check" :size="16" /> Rate {{ $order->supplier->name }}</a>
                @endcan
            @endif
            @if ($canChange)
                <a href="{{ route('purchase-orders.edit', $order) }}" class="btn">Edit</a>
            @endif
        </div>
    </div>

    @if ($order->status === 'submitted' && $order->isRequestedBy($me) && $me->can('purchase_orders.approve'))
        <p class="notice">You asked for this order, so someone else has to approve it.</p>
    @endif

    @if ($interest !== null)
        <p class="notice notice-warning">You’ve declared an interest in {{ $order->supplier?->name }} ({{ mb_strtolower($interest->kindLabel()) }}). Think about asking someone else to deal with this order.</p>
    @endif

    @if ($budgetCheck !== null)
        <p @class(['notice', 'notice-warning' => $budgetCheck['left_after'] < 0])>
            {{ $budgetCheck['department'] }} budget {{ $budgetCheck['year'] }}: {{ \App\Models\PurchaseOrder::money($budgetCheck['used']) }} of {{ \App\Models\PurchaseOrder::money($budgetCheck['budget']) }} used.
            @if ($budgetCheck['left_after'] < 0)
                <strong>Approving this order goes {{ \App\Models\PurchaseOrder::money(-$budgetCheck['left_after']) }} over budget.</strong>
            @else
                {{ \App\Models\PurchaseOrder::money($budgetCheck['left_after']) }} left after this order.
            @endif
        </p>
    @endif

    <div class="ticket-layout">
        <div>
            <div class="card table-scroll">
                <table class="access-table">
                    @php($tracksArrival = in_array($order->status, ['approved', 'received'], true))
                    <thead><tr><th>Item</th><th class="num">Quantity</th>@if ($tracksArrival)<th class="num">Arrived</th>@endif<th class="num">Price each</th><th class="num">Total</th></tr></thead>
                    <tbody>
                        @foreach ($order->lines as $line)
                            <tr>
                                <td>
                                    {{ $line->description }}
                                    @if ($line->stockItem)
                                        <br><small class="muted">Stock: @can('stock.view')<a href="{{ route('stock.show', $line->stockItem) }}">{{ $line->stockItem->sku }}</a>@else{{ $line->stockItem->sku }}@endcan</small>
                                    @endif
                                </td>
                                <td class="num">{{ number_format($line->quantity) }}</td>
                                @if ($tracksArrival)
                                    <td @class(['num', 'nowrap', 'muted' => $line->received_quantity === 0])>{{ number_format($line->received_quantity) }}{{ $line->outstanding() === 0 ? ' ✓' : '' }}</td>
                                @endif
                                <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($line->unit_price_cents) }}</td>
                                <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($line->totalCents()) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td colspan="{{ $tracksArrival ? 4 : 3 }}">Total</td><td class="num nowrap">{{ \App\Models\PurchaseOrder::money($order->total_cents) }}</td></tr></tfoot>
                </table>
            </div>

            @if ($canReceive)
                <form method="POST" action="{{ route('purchase-orders.receive', $order) }}" class="card po-receive" id="receive">
                    @csrf
                    <h3 class="sub-title">Book in what arrived</h3>
                    <p class="muted small">Fill in how many came for each line. The order is received once everything has arrived{{ $warehouses !== null ? ', and stock items go into the warehouse you choose' : '' }}.</p>
                    @error('received') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Item</th><th class="num">Still to come</th><th class="po-qty">Arrived now</th></tr></thead>
                            <tbody>
                                @foreach ($order->lines as $line)
                                    @continue($line->outstanding() === 0)
                                    <tr>
                                        <td>{{ $line->description }}</td>
                                        <td class="num">{{ number_format($line->outstanding()) }}</td>
                                        <td>
                                            <input type="number" name="received[{{ $line->id }}]" min="0" max="{{ $line->outstanding() }}" value="{{ old("received.{$line->id}", $line->outstanding()) }}" aria-label="Arrived now: {{ $line->description }}">
                                            @error("received.{$line->id}") <p class="field-error">{{ $message }}</p> @enderror
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="reply-actions">
                        @if ($warehouses !== null)
                            <label class="field">
                                <span>Into warehouse</span>
                                <select name="warehouse_id" @error('warehouse_id') aria-invalid="true" @enderror>
                                    <option value="">Choose…</option>
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id', $warehouses->count() === 1 ? $warehouse->id : '') === (string) $warehouse->id)>{{ $warehouse->name }} ({{ $warehouse->code }})</option>
                                    @endforeach
                                </select>
                                @error('warehouse_id') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        @endif
                        <button type="submit" class="btn btn-primary"><x-icon name="package" :size="16" /> Book in</button>
                    </div>
                </form>
            @endif

            @if ($order->description)
                <div class="card ticket-description">
                    <div class="prose">{!! nl2br(e($order->description)) !!}</div>
                </div>
            @endif

            <h3 class="sub-title" id="timeline">Timeline</h3>
            <ol class="timeline">
                @foreach ($order->notes as $note)
                    @if ($note->change !== null)
                        <li class="timeline-item">
                            <p class="event">
                                <x-icon name="clock" :size="14" />
                                <span><strong>{{ $note->user?->name ?? 'Someone' }}</strong> {{ $note->change }}</span>
                                <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                            </p>
                        </li>
                    @endif
                    @if ($note->body !== null)
                        <li class="timeline-item is-comment">
                            <div class="card comment">
                                <div class="comment-head">
                                    <span class="avatar-initials avatar-sm">{{ $note->user?->initials() ?? '?' }}</span>
                                    <strong>{{ $note->user?->name ?? 'Someone' }}</strong>
                                    <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                                </div>
                                <div class="prose">{!! nl2br(e($note->body)) !!}</div>
                            </div>
                        </li>
                    @endif
                @endforeach
            </ol>

            @if ($canNote)
                <form method="POST" action="{{ route('purchase-orders.notes.store', $order) }}" class="card reply">
                    @csrf
                    <label for="note-body" class="reply-label"><span class="avatar-initials avatar-sm">{{ $me->initials() }}</span> Add a note</label>
                    <textarea id="note-body" name="body" rows="3" required placeholder="Quote received, delivery date, questions for the approver…">{{ old('body') }}</textarea>
                    @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="reply-actions">
                        <button type="submit" class="btn btn-primary"><x-icon name="message" :size="16" /> Add note</button>
                    </div>
                </form>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($moves !== [])
                <div class="card po-moves">
                    <h3 class="sub-title">{{ in_array('approve', $moves, true) ? 'Your decision' : 'Next step' }}</h3>
                    <form method="POST" action="{{ route('purchase-orders.move', [$order, $moves[0]]) }}">
                        @csrf
                        @if (array_intersect($moves, ['approve', 'reject', 'reopen', 'cancel']) !== [])
                            <label class="field">
                                <span>Note <small>{{ in_array('reject', $moves, true) ? '(needed to reject)' : '(optional)' }}</small></span>
                                <textarea name="note" rows="3" maxlength="2000" @error('note') aria-invalid="true" @enderror>{{ old('note') }}</textarea>
                            </label>
                        @endif
                        @error('note') <p class="field-error">{{ $message }}</p> @enderror
                        @foreach ($moves as $move)
                            <button type="submit" formaction="{{ route('purchase-orders.move', [$order, $move]) }}" class="{{ $buttons[$move]['class'] }}"
                                @isset($buttons[$move]['confirm']) data-confirm-click="{{ $buttons[$move]['confirm'] }}" @endisset>{{ $buttons[$move]['label'] }}</button>
                        @endforeach
                    </form>
                </div>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Supplier</dt><dd><a href="{{ route('suppliers.show', $order->supplier) }}">{{ $order->supplier->name }}</a> @unless ($order->supplier->canBeOrderedFrom()) <span class="pill pill-fail">{{ $order->supplier->statusLabel() }}</span> @endunless</dd>
                    <dt>Requested by</dt><dd>{{ $order->requester?->name ?? '—' }}</dd>
                    <dt>Needed by</dt><dd>@if ($order->needed_by)<span @class(['due-badge', 'is-overdue' => $order->isLate()])>{{ $order->needed_by->format('j M Y') }}</span>@else — @endif</dd>
                    @if ($order->workOrder)
                        <dt>Work order</dt><dd>@can('work_orders.view')<a href="{{ route('work-orders.show', $order->workOrder) }}">#{{ $order->workOrder->id }} {{ $order->workOrder->title }}</a>@else #{{ $order->workOrder->id }} @endcan</dd>
                    @endif
                    @can('invoices.view')
                        @foreach ($order->invoices as $invoice)
                            <dt>{{ $loop->first ? 'Invoices' : '' }}</dt><dd><a href="{{ route('invoices.show', $invoice) }}">{{ $invoice->number }}</a> @include('invoices._status')</dd>
                        @endforeach
                    @endcan
                    @can('shipments.view')
                        @foreach ($order->shipments as $shipment)
                            <dt>{{ $loop->first ? 'Shipments' : '' }}</dt><dd><a href="{{ route('shipments.index', ['tab' => 'all', 'q' => '#'.$shipment->id]) }}">#{{ $shipment->id }}</a> @include('shipments._status')</dd>
                        @endforeach
                    @endcan
                    @if ($order->submitted_at)
                        <dt>Submitted</dt><dd>{{ $order->submitted_at->format('j M Y, H:i') }}</dd>
                    @endif
                    @if ($order->decided_at)
                        <dt>{{ $order->status === 'rejected' ? 'Rejected' : 'Approved' }}</dt><dd>{{ $order->decided_at->format('j M Y') }} by {{ $order->decider?->name ?? 'someone' }}</dd>
                    @endif
                    @if ($order->received_at)
                        <dt>Received</dt><dd>{{ $order->received_at->format('j M Y, H:i') }}</dd>
                    @endif
                </dl>
            </div>
            @can('purchase_orders.delete')
                <form method="POST" action="{{ route('purchase-orders.destroy', $order) }}" data-confirm="Remove purchase order #{{ $order->id }} with its lines and timeline?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this purchase order</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
