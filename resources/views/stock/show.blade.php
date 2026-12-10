@extends('layouts.app')

@section('title', $item->name)

@section('content')
    <a href="{{ route('stock.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stock</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $item->name }}</h2>
            <p class="page-sub">
                {{ $item->sku }} · <strong>{{ $item->onHand() }}</strong> {{ $item->unit }} on hand
                @if ($item->isLow()) · <span class="pill pill-fail">Below minimum of {{ $item->min_level }}</span> @endif
            </p>
        </div>
        <div class="page-head-actions">
            @if ($canReorder)
                <a href="{{ route('purchase-orders.create', ['stock_item' => $item->id]) }}" class="btn btn-primary"><x-icon name="receipt" :size="16" /> Reorder</a>
            @endif
            @can('stock.edit')
                <a href="{{ route('stock.edit', $item) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">By warehouse</h3>
            @if ($warehouses->isEmpty())
                <p class="muted">No warehouses yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Warehouse</th><th>Code</th><th class="num">Quantity</th></tr></thead>
                        <tbody>
                            @foreach ($warehouses as $warehouse)
                                <tr>
                                    <td>{{ $warehouse->name }}</td>
                                    <td>{{ $warehouse->code }}</td>
                                    <td @class(['num', 'muted' => $levels[$warehouse->id] === 0])>{{ $levels[$warehouse->id] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($batches->isNotEmpty())
                <h3 class="sub-title">Batches</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Lot</th><th>Warehouse</th><th>Expires</th><th class="num">Left</th>@if ($canAdjust)<th></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($batches as $batch)
                                <tr>
                                    <td>{{ $batch->lot_number }}</td>
                                    <td>{{ $batch->warehouse->name }}</td>
                                    <td class="nowrap">
                                        {{ $batch->expires_on->format('j M Y') }}
                                        @if ($batch->isExpired()) <div class="due-badge is-overdue">expired</div> @elseif ($batch->expiresSoon()) <div class="due-badge is-due-today">{{ $batch->daysLeft() === 0 ? 'expires today' : 'in '.$batch->daysLeft().' '.str('day')->plural($batch->daysLeft()) }}</div> @endif
                                    </td>
                                    <td class="num">{{ $batch->quantity }}</td>
                                    @if ($canAdjust)
                                        <td>
                                            <form method="POST" action="{{ route('stock.batches.dispose', $batch) }}" data-confirm="Take the {{ $batch->quantity }} {{ $item->unit }} left of batch {{ $batch->lot_number }} out of stock?">
                                                @csrf
                                                <button type="submit" class="link-btn danger small">Dispose of</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted small">Goods out use the batch that expires first.</p>
            @endif

            <h3 class="sub-title">Movements</h3>
            @if ($movements->isEmpty())
                <p class="muted">Nothing recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>What</th><th class="num">Change</th><th>Reason</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($movements as $movement)
                                <tr>
                                    <td class="nowrap">{{ $movement->created_at->format('j M Y, H:i') }}</td>
                                    <td>{{ $movement->summary() }}</td>
                                    <td class="num nowrap">{{ $movement->kind === 'move' ? '↔' : ($movement->change > 0 ? '+'.$movement->change : ($movement->change < 0 ? '−'.abs($movement->change) : '0')) }}</td>
                                    <td>
                                        @if ($movement->workOrder && $canSeeWorkOrders)
                                            <a href="{{ route('work-orders.show', $movement->workOrder) }}">{{ $movement->reason }}</a>
                                        @elseif ($movement->purchaseOrder && $canSeePurchaseOrders)
                                            <a href="{{ route('purchase-orders.show', $movement->purchaseOrder) }}">{{ $movement->reason }}</a>
                                        @else
                                            {{ $movement->reason ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="nowrap">{{ $movement->user?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($item->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($item->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($canAdjust && $warehouses->isNotEmpty())
                <div class="card po-moves">
                    <h3 class="sub-title">Record</h3>
                    <form method="POST" action="{{ route('stock.move', $item) }}">
                        @csrf
                        <label class="field">
                            <span>What happened</span>
                            <select name="kind">
                                @foreach (\App\Models\StockItem::MOVEMENTS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('kind', 'in') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Warehouse</span>
                            <select name="warehouse_id">
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }} ({{ $levels[$warehouse->id] }})</option>
                                @endforeach
                            </select>
                            @error('warehouse_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div data-show-for="kind:move">
                            <label class="field">
                                <span>Move to</span>
                                <select name="to_warehouse_id">
                                    @foreach ($warehouses as $warehouse)
                                        <option value="{{ $warehouse->id }}" @selected((string) old('to_warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                                    @endforeach
                                </select>
                                @error('to_warehouse_id') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <label class="field">
                            <span>Quantity <small>(for a count: how many are there)</small></span>
                            <input type="number" name="quantity" min="0" max="1000000" required value="{{ old('quantity') }}" @error('quantity') aria-invalid="true" @enderror>
                            @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Reason <small>(needed for goods out)</small></span>
                            <input type="text" name="reason" maxlength="200" value="{{ old('reason') }}" placeholder="e.g. Work order #12, delivery note 4471" @error('reason') aria-invalid="true" @enderror>
                            @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Record</button>
                    </form>
                </div>
            @endif
            @if ($canAdjust && $warehouses->isNotEmpty())
                <form method="POST" action="{{ route('stock.batches.store', $item) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Goods in with an expiry date</h3>
                    <label class="field">
                        <span>Warehouse</span>
                        <select name="warehouse_id" required>
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Quantity</span>
                            <input type="number" name="quantity" min="1" max="1000000" required value="{{ $errors->batch->any() ? old('quantity') : '' }}" @error('quantity', 'batch') aria-invalid="true" @enderror>
                            @error('quantity', 'batch') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Expires</span>
                            <input type="date" name="expires_on" required min="{{ today()->addDay()->toDateString() }}" value="{{ old('expires_on') }}" @error('expires_on', 'batch') aria-invalid="true" @enderror>
                            @error('expires_on', 'batch') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Lot or batch number</span>
                        <input type="text" name="lot_number" maxlength="60" required value="{{ old('lot_number') }}" @error('lot_number', 'batch') aria-invalid="true" @enderror>
                        @error('lot_number', 'batch') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn">Book in batch</button>
                </form>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Unit</dt><dd>{{ $item->unit }}</dd>
                    <dt>Minimum</dt><dd>{{ $item->min_level ?: 'Not set' }}</dd>
                    <dt>Reorder</dt><dd>{{ $item->reorder_quantity ?: '—' }}</dd>
                    <dt>Supplier</dt><dd>@if ($item->supplier)@can('suppliers.view')<a href="{{ route('suppliers.show', $item->supplier) }}">{{ $item->supplier->name }}</a>@else{{ $item->supplier->name }}@endcan @else — @endif</dd>
                    <dt>Price each</dt><dd>{{ $item->unit_price_cents === null ? '—' : \App\Models\PurchaseOrder::money($item->unit_price_cents) }}</dd>
                </dl>
            </div>
            @can('stock.delete')
                <form method="POST" action="{{ route('stock.destroy', $item) }}" data-confirm="Remove {{ $item->name }} and its history?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this item</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
