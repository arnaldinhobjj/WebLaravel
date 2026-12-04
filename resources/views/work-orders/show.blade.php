@extends('layouts.app')

@section('title', 'Work order #'.$order->id)

@section('content')
    <a href="{{ route('work-orders.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Work orders</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">#{{ $order->id }} {{ $order->title }}</h2>
            <p class="page-sub">
                @include('work-orders._status')
                <span class="pill priority-{{ $order->priority }}">{{ \App\Models\WorkOrder::PRIORITIES[$order->priority] ?? $order->priority }}</span>
                Raised by {{ $order->requester?->name ?? 'someone' }} {{ $order->created_at->diffForHumans() }}
            </p>
        </div>
        <div class="page-head-actions">
            @can('purchase_orders.create')
                @if ($order->isActive())
                    <a href="{{ route('purchase-orders.create', ['work_order' => $order->id]) }}" class="btn"><x-icon name="receipt" :size="16" /> Order parts</a>
                @endif
            @endcan
            @can('work_orders.edit')
                <a href="{{ route('work-orders.edit', $order) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($order->description)
                <div class="card ticket-description">
                    <div class="prose">{!! nl2br(e($order->description)) !!}</div>
                </div>
            @endif

            @php $doneCount = $order->items->whereNotNull('done_at')->count(); @endphp
            <h3 class="sub-title" id="checklist">Checklist @if ($order->items->isNotEmpty()) <span class="muted small">{{ $doneCount }} of {{ $order->items->count() }} done</span> @endif</h3>
            @if ($order->items->isEmpty() && ! $canWork)
                <p class="muted">No checklist.</p>
            @else
                <ul class="card checklist">
                    @foreach ($order->items as $item)
                        <li @class(['checklist-item', 'is-done' => $item->done_at !== null])>
                            @if ($canWork)
                                <form method="POST" action="{{ route('work-orders.items.toggle', [$order, $item]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="checklist-box" aria-pressed="{{ $item->done_at ? 'true' : 'false' }}" title="{{ $item->done_at ? 'Mark as not done' : 'Mark as done' }}">
                                        @if ($item->done_at) <x-icon name="check" :size="14" /> @endif
                                        <span class="sr-only">{{ $item->label }}</span>
                                    </button>
                                </form>
                            @else
                                <span class="checklist-box" aria-hidden="true">@if ($item->done_at) <x-icon name="check" :size="14" /> @endif</span>
                            @endif
                            <span class="checklist-label">{{ $item->label }}</span>
                            @if ($item->done_at)
                                <span class="muted small">{{ $item->doneBy?->name ?? 'Someone' }}, {{ $item->done_at->format('j M H:i') }}</span>
                            @endif
                        </li>
                    @endforeach
                    @if ($canWork)
                        <li class="checklist-add">
                            <form method="POST" action="{{ route('work-orders.items.store', $order) }}" class="inline-form">
                                @csrf
                                <label class="sr-only" for="new-step">New step</label>
                                <input id="new-step" type="text" name="label" maxlength="200" required placeholder="Add a step">
                                <button type="submit" class="btn btn-sm"><x-icon name="plus" :size="14" /> Add</button>
                            </form>
                            @error('label') <p class="field-error">{{ $message }}</p> @enderror
                        </li>
                    @endif
                </ul>
            @endif

            @if ($parts !== null && ($parts !== [] || $canTakeParts))
                @php $partsCost = array_sum(array_map(fn ($part) => $part['cost_cents'] ?? 0, $parts)); @endphp
                <h3 class="sub-title" id="parts">Parts used @if ($partsCost > 0) <span class="muted small">{{ \App\Models\PurchaseOrder::money($partsCost) }}</span> @endif</h3>
                <div class="card">
                    @if ($parts === [])
                        <p class="muted">No parts taken from stock yet.</p>
                    @else
                        <div class="table-scroll">
                            <table class="access-table">
                                <thead><tr><th>Part</th><th class="num">Used</th><th class="num">Cost</th>@if ($canWork)<th></th>@endif</tr></thead>
                                <tbody>
                                    @foreach ($parts as $part)
                                        <tr>
                                            <td><a href="{{ route('stock.show', $part['item']) }}">{{ $part['item']->name }}</a> <span class="muted small">{{ $part['item']->sku }}</span></td>
                                            <td class="num nowrap">{{ $part['quantity'] }} <span class="muted small">{{ $part['item']->unit }}</span></td>
                                            <td class="num nowrap">{{ $part['cost_cents'] === null ? '—' : \App\Models\PurchaseOrder::money($part['cost_cents']) }}</td>
                                            @if ($canWork)
                                                <td>
                                                    <details class="inline-edit">
                                                        <summary class="link-btn">Return</summary>
                                                        <form method="POST" action="{{ route('work-orders.parts.return', $order) }}">
                                                            @csrf
                                                            <input type="hidden" name="stock_item_id" value="{{ $part['item']->id }}">
                                                            <label class="field"><span>How many</span><input type="number" name="quantity" min="1" max="{{ $part['quantity'] }}" value="{{ $part['quantity'] }}" required></label>
                                                            <label class="field">
                                                                <span>To</span>
                                                                <select name="warehouse_id">
                                                                    @foreach ($warehouses as $warehouse)
                                                                        <option value="{{ $warehouse->id }}" @selected($warehouse->id === $part['warehouse_id'])>{{ $warehouse->name }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                            <button type="submit" class="btn">Return to stock</button>
                                                        </form>
                                                    </details>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @error('return') <p class="field-error">{{ $message }}</p> @enderror
                    @if ($canTakeParts)
                        @if ($stockItems->isEmpty())
                            <p class="muted small">Nothing is in stock to take.</p>
                        @else
                            <form method="POST" action="{{ route('work-orders.parts.take', $order) }}" class="parts-form">
                                @csrf
                                <label class="field">
                                    <span>Part</span>
                                    <select name="stock_item_id" required>
                                        @foreach ($stockItems as $stockItem)
                                            <option value="{{ $stockItem->id }}" @selected((string) old('stock_item_id') === (string) $stockItem->id)>{{ $stockItem->name }} ({{ (int) $stockItem->on_hand }} {{ $stockItem->unit }})</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="field">
                                    <span>From</span>
                                    <select name="warehouse_id">
                                        @foreach ($warehouses as $warehouse)
                                            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="field parts-quantity">
                                    <span>How many</span>
                                    <input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity', 1) }}">
                                </label>
                                <button type="submit" class="btn"><x-icon name="minus" :size="14" /> Take from stock</button>
                            </form>
                            @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                        @endif
                    @endif
                </div>
            @endif

            <h3 class="sub-title" id="timeline">Timeline</h3>
            @if ($order->notes->isEmpty())
                <p class="muted">Nothing yet.</p>
            @else
                <ol class="timeline">
                    @foreach ($order->notes as $note)
                        <li @class(['timeline-item', 'is-comment' => $note->body !== null])>
                            @if ($note->body !== null)
                                <div class="card comment">
                                    <div class="comment-head">
                                        <span class="avatar-initials avatar-sm">{{ $note->user?->initials() ?? '?' }}</span>
                                        <strong>{{ $note->user?->name ?? 'Someone' }}</strong>
                                        <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                                    </div>
                                    <div class="prose">{!! nl2br(e($note->body)) !!}</div>
                                </div>
                            @else
                                <p class="event">
                                    <x-icon name="clock" :size="14" />
                                    <span><strong>{{ $note->user?->name ?? 'Someone' }}</strong> {{ $note->change }}</span>
                                    <time class="muted" datetime="{{ $note->created_at->toIso8601String() }}" title="{{ $note->created_at->format('j M Y, H:i') }}">{{ $note->created_at->diffForHumans() }}</time>
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            @endif

            @if ($canNote)
                <form method="POST" action="{{ route('work-orders.notes.store', $order) }}" class="card reply">
                    @csrf
                    <label for="note-body" class="reply-label"><span class="avatar-initials avatar-sm">{{ $me->initials() }}</span> Add a note</label>
                    <textarea id="note-body" name="body" rows="3" required placeholder="Progress, parts ordered, access needed…">{{ old('body') }}</textarea>
                    @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="reply-actions">
                        <button type="submit" class="btn btn-primary"><x-icon name="message" :size="16" /> Add note</button>
                    </div>
                </form>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($canWork)
                <div class="card">
                    <h3 class="sub-title">Status</h3>
                    <form method="POST" action="{{ route('work-orders.status', $order) }}" class="details-form">
                        @csrf
                        @method('PATCH')
                        <label class="field">
                            <span class="sr-only">Status</span>
                            <select name="status">
                                @foreach (\App\Models\WorkOrder::STATUSES as $value => $label)
                                    <option value="{{ $value }}" @selected($order->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        @if ($order->maintenanceTask && $order->isActive())
                            <p class="muted small">Setting it to Done also logs “{{ $order->maintenanceTask->name }}” as done today.</p>
                        @endif
                        <button type="submit" class="btn btn-primary">Change status</button>
                    </form>
                </div>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Assigned to</dt><dd>{{ $order->assignee?->name ?? 'Nobody yet' }}</dd>
                    <dt>Due</dt><dd>@include('work-orders._due')</dd>
                    <dt>Where</dt>
                    <dd>
                        @if ($order->building)
                            @can('buildings.view')<a href="{{ route('buildings.show', $order->building) }}">{{ $order->building->label() }}</a>@else{{ $order->building->label() }}@endcan{{ $order->location ? ' · '.$order->location : '' }}
                        @else
                            {{ $order->location ?? '—' }}
                        @endif
                    </dd>
                    @if ($order->equipment)
                        <dt>Equipment</dt><dd>@can('equipment.view')<a href="{{ route('equipment.show', $order->equipment) }}">{{ $order->equipment->label() }}</a>@else{{ $order->equipment->label() }}@endcan</dd>
                    @endif
                    @if ($order->maintenanceTask)
                        <dt>From</dt><dd>@can('maintenance.view')<a href="{{ route('maintenance.show', $order->maintenanceTask) }}">{{ $order->maintenanceTask->name }}</a>@else{{ $order->maintenanceTask->name }}@endcan</dd>
                    @endif
                    @if ($order->incident)
                        <dt>Incident</dt><dd>@if ($incidentVisible)<a href="{{ route('incidents.show', $order->incident) }}">#{{ $order->incident->id }} {{ $order->incident->title }}</a>@else #{{ $order->incident->id }} @endif</dd>
                    @endif
                    @can('purchase_orders.view')
                        @foreach ($order->purchaseOrders as $purchase)
                            <dt>{{ $loop->first ? 'Purchases' : '' }}</dt><dd><a href="{{ route('purchase-orders.show', $purchase) }}">#{{ $purchase->id }}</a> @include('purchase-orders._status', ['order' => $purchase])</dd>
                        @endforeach
                    @endcan
                    @if ($order->completed_at)
                        <dt>{{ $order->status === 'cancelled' ? 'Cancelled' : 'Finished' }}</dt><dd>{{ $order->completed_at->format('j M Y, H:i') }}</dd>
                    @endif
                </dl>
            </div>
            @can('work_orders.delete')
                <form method="POST" action="{{ route('work-orders.destroy', $order) }}" data-confirm="Remove work order #{{ $order->id }} with its checklist and timeline?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this work order</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
