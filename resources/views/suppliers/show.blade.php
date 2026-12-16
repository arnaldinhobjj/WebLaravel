@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
    <a href="{{ route('suppliers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Suppliers</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $supplier->name }}</h2>
            <p class="page-sub">{{ $supplier->categoryLabel() }} · @include('suppliers._status')</p>
        </div>
        <div class="page-head-actions">
            @if ($supplier->canBeOrderedFrom())
                @can('purchase_orders.create')
                    <a href="{{ route('purchase-orders.create', ['supplier' => $supplier->id]) }}" class="btn"><x-icon name="receipt" :size="16" /> New purchase order</a>
                @endcan
            @endif
            @can('suppliers.edit')
                <a href="{{ route('suppliers.edit', $supplier) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    @unless ($supplier->canBeOrderedFrom())
        <p class="notice notice-warning">{{ $supplier->name }} is {{ mb_strtolower($supplier->statusLabel()) }}: new purchase orders can’t go to it.</p>
    @endunless

    <div class="ticket-layout">
        <div>
            @if ($orders !== null)
                <h3 class="sub-title">Purchase orders</h3>
                @if ($orders->isEmpty())
                    <p class="muted">Nothing ordered from {{ $supplier->name }} yet.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Order</th><th>Status</th><th>Requested by</th><th class="num">Total</th></tr></thead>
                            <tbody>
                                @foreach ($orders as $order)
                                    <tr>
                                        <td><a href="{{ route('purchase-orders.show', $order) }}">#{{ $order->id }} {{ $order->title }}</a></td>
                                        <td>@include('purchase-orders._status')</td>
                                        <td>{{ $order->requester?->name ?? '—' }}</td>
                                        <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($order->total_cents) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
            @if ($contracts !== null)
                <h3 class="sub-title">Contracts @can('contracts.create') <a href="{{ route('contracts.create', ['supplier' => $supplier->id]) }}" class="link-btn small">Add</a> @endcan</h3>
                @if ($contracts->isEmpty())
                    <p class="muted">No contracts with {{ $supplier->name }}.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Contract</th><th>State</th><th class="num">A year</th></tr></thead>
                            <tbody>
                                @foreach ($contracts as $contract)
                                    <tr>
                                        <td><a href="{{ route('contracts.show', $contract) }}">{{ $contract->title }}</a></td>
                                        <td class="nowrap">@include('contracts._state')</td>
                                        <td class="num nowrap">{{ $contract->annual_value_cents === null ? '—' : \App\Models\PurchaseOrder::money($contract->annual_value_cents) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
            @if ($shipments !== null && $shipments->isNotEmpty())
                <h3 class="sub-title">Shipments</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Shipment</th><th>Expected</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($shipments as $shipment)
                                <tr>
                                    <td><a href="{{ route('shipments.index', ['tab' => 'all', 'q' => '#'.$shipment->id]) }}">#{{ $shipment->id }} {{ $shipment->title }}</a></td>
                                    <td class="nowrap">{{ $shipment->expected_on?->format('j M Y') ?? '—' }}</td>
                                    <td>@include('shipments._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($discrepancies !== null && $discrepancies->isNotEmpty())
                <h3 class="sub-title">Delivery problems @if ($open = $discrepancies->filter->isOpen()->count()) <span class="pill status-waiting">{{ $open }} open</span> @endif <a href="{{ route('discrepancies.index', ['tab' => 'all', 'supplier' => $supplier->id]) }}" class="link-btn small">All</a></h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Received</th><th>Item</th><th>Value</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($discrepancies as $discrepancy)
                                <tr>
                                    <td class="nowrap">{{ $discrepancy->received_on->format('j M Y') }}</td>
                                    <td>{{ $discrepancy->item }} <div class="muted small">{{ \App\Models\DeliveryDiscrepancy::KINDS[$discrepancy->kind] }}</div></td>
                                    <td class="nowrap">{{ $discrepancy->value_cents !== null ? \App\Models\PurchaseOrder::money($discrepancy->value_cents) : '—' }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-pass' => $discrepancy->status === 'resolved', 'status-closed' => $discrepancy->status === 'written_off'])>{{ \App\Models\DeliveryDiscrepancy::STATUSES[$discrepancy->status] }}</span>
                                        @if ($discrepancy->needsChasing()) <div class="due-badge is-overdue">raised {{ $discrepancy->raised_on->format('j M') }}</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($returns !== null && $returns->isNotEmpty())
                <h3 class="sub-title">Returns @if ($open = $returns->filter->isOpen()->count()) <span class="pill status-waiting">{{ $open }} open</span> @endif <a href="{{ route('supplier-returns.index', ['tab' => 'all', 'supplier' => $supplier->id]) }}" class="link-btn small">All</a></h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Return</th><th>Items</th><th>Value</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($returns as $return)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('supplier-returns.show', $return) }}">{{ $return->number() }}</a> <div class="muted small">{{ $return->created_at->format('j M Y') }}</div></td>
                                    <td>{{ $return->lines->map(fn ($line) => "{$line->quantity} × {$line->description}")->implode(', ') }}</td>
                                    <td class="nowrap">{{ $return->valueCents() > 0 ? \App\Models\PurchaseOrder::money($return->valueCents()) : '—' }}</td>
                                    <td>
                                        <span @class(['pill', 'pill-pass' => $return->status === 'credited', 'status-closed' => $return->status === 'closed'])>{{ \App\Models\SupplierReturn::STATUSES[$return->status] }}</span>
                                        @if ($return->isLate()) <div class="due-badge is-overdue">late</div> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($ratings->isNotEmpty())
                <h3 class="sub-title">Ratings</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>Who</th><th>For</th>@foreach (\App\Models\SupplierRating::CRITERIA as $label)<th class="num">{{ $label }}</th>@endforeach<th>Comment</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($ratings as $rating)
                                <tr>
                                    <td class="nowrap">{{ $rating->created_at->format('j M Y') }}</td>
                                    <td>{{ $rating->user?->name ?? '—' }}</td>
                                    <td>
                                        @if ($rating->purchaseOrder)
                                            @can('purchase_orders.view')<a href="{{ route('purchase-orders.show', $rating->purchaseOrder) }}">#{{ $rating->purchaseOrder->id }}</a>@else#{{ $rating->purchaseOrder->id }}@endcan
                                        @else
                                            <span class="muted">General</span>
                                        @endif
                                    </td>
                                    @foreach (array_keys(\App\Models\SupplierRating::CRITERIA) as $criterion)
                                        <td class="num">{{ $rating->{$criterion} }}</td>
                                    @endforeach
                                    <td>{{ $rating->comment ?? '' }}</td>
                                    <td class="nowrap">
                                        @if ($rating->user_id === auth()->id() || auth()->user()->can('suppliers.edit'))
                                            @can('suppliers.rate')
                                                <form method="POST" action="{{ route('suppliers.ratings.destroy', [$supplier, $rating]) }}" data-confirm="Remove this rating?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="link-btn danger small">Remove</button>
                                                </form>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($supplier->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($supplier->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Scorecard</h3>
                @if ($scorecard === null)
                    <p class="muted">Nobody has rated {{ $supplier->name }} yet.</p>
                @else
                    <p>@include('suppliers._score', ['score' => $scorecard['overall']]) <span class="muted small">from {{ $scorecard['count'] }} {{ str('rating')->plural($scorecard['count']) }}</span></p>
                    <dl class="profile-facts">
                        @foreach (\App\Models\SupplierRating::CRITERIA as $criterion => $label)
                            <dt>{{ $label }}</dt><dd>{{ number_format($scorecard[$criterion], 1) }}</dd>
                        @endforeach
                    </dl>
                @endif
            </div>
            @if ($ordersToRate !== null)
                <form method="POST" action="{{ route('suppliers.rate', $supplier) }}" class="card" id="rate">
                    @csrf
                    <h3 class="sub-title">Rate them</h3>
                    <label class="field">
                        <span>For</span>
                        <select name="purchase_order_id" @error('purchase_order_id') aria-invalid="true" @enderror>
                            <option value="">Not for one order</option>
                            @foreach ($ordersToRate as $order)
                                <option value="{{ $order->id }}" @selected((string) old('purchase_order_id', $chosenOrder) === (string) $order->id)>#{{ $order->id }} {{ $order->title }}</option>
                            @endforeach
                        </select>
                        @error('purchase_order_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @foreach (\App\Models\SupplierRating::CRITERIA as $criterion => $label)
                        <label class="field">
                            <span>{{ $label }}</span>
                            <select name="{{ $criterion }}" required>
                                @foreach (\App\Models\SupplierRating::SCORES as $value => $word)
                                    <option value="{{ $value }}" @selected((int) old($criterion, 4) === $value)>{{ $value }} – {{ $word }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                    <label class="field">
                        <span>Comment <small>(optional)</small></span>
                        <input type="text" name="comment" maxlength="300" value="{{ old('comment') }}" placeholder="e.g. Two days late, but well packed">
                    </label>
                    <button type="submit" class="btn btn-primary">Save rating</button>
                </form>
            @endif
            <div class="card" id="certificates">
                <h3 class="sub-title">Certificates</h3>
                @if ($certificates->isEmpty())
                    <p class="muted">None on file.</p>
                @else
                    <ul class="plain-list">
                        @foreach ($certificates as $certificate)
                            <li>
                                <strong>{{ $certificate->typeLabel() }}</strong>
                                @if ($certificate->reference) <small class="muted nowrap">· {{ $certificate->reference }}</small> @endif
                                @if ($certificate->covers_subcontractors) <small class="muted nowrap">· covers their subcontractors</small> @endif
                                <div class="certificate-row">
                                    @include('suppliers._certificate-state')
                                    @can('suppliers.edit')
                                        <form method="POST" action="{{ route('suppliers.certificates.destroy', [$supplier, $certificate]) }}" data-confirm="Remove this certificate?" class="certificate-remove">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-btn danger small" aria-label="Remove {{ $certificate->typeLabel() }}">Remove</button>
                                        </form>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @can('suppliers.edit')
                    <details @if ($errors->hasAny(['type', 'expires_on'])) open @endif>
                        <summary class="link-btn">Add or renew a certificate</summary>
                        <form method="POST" action="{{ route('suppliers.certificates.store', $supplier) }}">
                            @csrf
                            <label class="field">
                                <span>Kind</span>
                                <select name="type" required>
                                    @foreach (\App\Models\SupplierCertificate::TYPES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>Reference <small>(optional)</small></span>
                                <input type="text" name="reference" maxlength="100" value="{{ old('reference') }}" placeholder="Policy or certificate number">
                            </label>
                            <label class="field">
                                <span>Valid until</span>
                                <input type="date" name="expires_on" required value="{{ old('expires_on') }}" @error('expires_on') aria-invalid="true" @enderror>
                                @error('expires_on') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="check">
                                <input type="checkbox" name="covers_subcontractors" value="1" @checked(old('covers_subcontractors'))>
                                <span>Public liability also covers their subcontractors <small class="muted">(extra cover they've paid for)</small></span>
                            </label>
                            <button type="submit" class="btn btn-sm btn-primary">Save</button>
                        </form>
                    </details>
                @endcan
            </div>
            <div class="card">
                <dl class="profile-facts">
                    <dt>Contact</dt><dd>{{ $supplier->contact_name ?? '—' }}</dd>
                    <dt>Email</dt><dd>@if ($supplier->email)<a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a>@else — @endif</dd>
                    <dt>Phone</dt><dd>@if ($supplier->phone)<a href="tel:{{ preg_replace('/[^\d+]/', '', $supplier->phone) }}">{{ $supplier->phone }}</a>@else — @endif</dd>
                    <dt>Account</dt><dd>{{ $supplier->account_number ?? '—' }}</dd>
                </dl>
            </div>
            @can('suppliers.delete')
                <form method="POST" action="{{ route('suppliers.destroy', $supplier) }}" data-confirm="Remove {{ $supplier->name }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this supplier</button></p>
                </form>
            @endcan
            <x-custom-field-values area="suppliers" :record="$supplier" />
        </aside>
    </div>
@endsection
