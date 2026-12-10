@extends('layouts.app')

@section('title', $return->number())

@section('content')
    <a href="{{ route('supplier-returns.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Returns to supplier</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $return->number() }} · {{ $return->supplier->name }}</h2>
            <p class="page-sub">
                {{ \App\Models\SupplierReturn::REASONS[$return->reason] }} ·
                <span @class(['pill', 'pill-pass' => $return->status === 'credited', 'status-closed' => $return->status === 'closed'])>{{ \App\Models\SupplierReturn::STATUSES[$return->status] }}</span>
                @if ($return->isLate()) <span class="due-badge is-overdue">late</span> @endif
            </p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Item</th><th>Quantity</th><th>Price each</th></tr></thead>
                    <tbody>
                        @foreach ($return->lines as $line)
                            <tr>
                                <td>{{ $line->description }} @if ($line->stockItem) <div class="muted small">Stock item {{ $line->stockItem->sku }}</div> @endif</td>
                                <td>{{ $line->quantity }}</td>
                                <td>{{ $line->unit_cents !== null ? \App\Models\PurchaseOrder::money($line->unit_cents) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <dl class="facts card">
                <dt>Started</dt><dd>{{ $return->created_at->format('j M Y') }}@if ($return->createdBy) by {{ $return->createdBy->name }}@endif</dd>
                @if ($return->discrepancy) <dt>For</dt><dd>{{ $return->discrepancy->item }}, arrived {{ $return->discrepancy->received_on->format('j M Y') }}</dd> @endif
                @if ($return->rma_reference) <dt>Return number</dt><dd>{{ $return->rma_reference }}, authorised {{ $return->authorised_on?->format('j M Y') }}</dd> @endif
                @if ($return->sent_on) <dt>Sent</dt><dd>{{ $return->sent_on->format('j M Y') }}@if ($return->warehouse) from {{ $return->warehouse->name }}@endif @if ($return->carrier) · {{ $return->carrier }}@endif @if ($return->tracking_number) · {{ $return->tracking_number }}@endif</dd> @endif
                @if ($return->status === 'credited') <dt>Credit</dt><dd>{{ \App\Models\PurchaseOrder::money((int) $return->credit_cents) }}, {{ $return->closed_on?->format('j M Y') }}</dd> @endif
                @if ($return->notes) <dt>Notes</dt><dd>{!! nl2br(e($return->notes)) !!}</dd> @endif
            </dl>
        </div>

        @can('supplier_returns.edit')
            @if ($return->isOpen())
                <aside class="ticket-sidebar">
                    @if ($return->status === 'requested')
                        <form method="POST" action="{{ route('supplier-returns.authorise', $return) }}" class="card">
                            @csrf
                            <h3 class="sub-title">Authorised by the supplier</h3>
                            <label class="field">
                                <span>Their return number</span>
                                <input type="text" name="rma_reference" maxlength="60" required value="{{ old('rma_reference') }}" @error('rma_reference', 'authorise') aria-invalid="true" @enderror>
                                @error('rma_reference', 'authorise') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-primary">Record authorisation</button>
                        </form>
                    @elseif ($return->status === 'authorised')
                        <form method="POST" action="{{ route('supplier-returns.send', $return) }}" class="card">
                            @csrf
                            <h3 class="sub-title">Sent back</h3>
                            <label class="field">
                                <span>Sent on</span>
                                <input type="date" name="sent_on" required max="{{ today()->toDateString() }}" value="{{ old('sent_on', today()->toDateString()) }}" @error('sent_on', 'send') aria-invalid="true" @enderror>
                                @error('sent_on', 'send') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            @if ($warehouses->isNotEmpty())
                                <label class="field">
                                    <span>Stock leaves from</span>
                                    <select name="warehouse_id" required @error('warehouse_id', 'send') aria-invalid="true" @enderror>
                                        <option value="">—</option>
                                        @foreach ($warehouses as $warehouse)
                                            <option value="{{ $warehouse->id }}" @selected((string) old('warehouse_id') === (string) $warehouse->id)>{{ $warehouse->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('warehouse_id', 'send') <p class="field-error">{{ $message }}</p> @enderror
                                </label>
                            @endif
                            <label class="field">
                                <span>Carrier <small class="muted">(optional)</small></span>
                                <input type="text" name="carrier" maxlength="80" value="{{ old('carrier') }}">
                            </label>
                            <label class="field">
                                <span>Tracking number <small class="muted">(optional)</small></span>
                                <input type="text" name="tracking_number" maxlength="80" value="{{ old('tracking_number') }}">
                            </label>
                            <button type="submit" class="btn btn-primary">Mark as sent</button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('supplier-returns.close', $return) }}" class="card">
                        @csrf
                        <h3 class="sub-title">{{ $return->status === 'sent' ? 'Credit received' : 'Close it' }}</h3>
                        <label class="field">
                            <span>Outcome</span>
                            <select name="outcome">
                                <option value="credited" @selected(old('outcome', $return->status === 'sent' ? 'credited' : 'closed') === 'credited')>Credited</option>
                                <option value="closed" @selected(old('outcome', $return->status === 'sent' ? 'credited' : 'closed') === 'closed')>Closed without a credit</option>
                            </select>
                        </label>
                        <label class="field">
                            <span>Credit, £</span>
                            <input type="text" name="credit" inputmode="decimal" value="{{ old('credit') }}" @error('credit', 'close') aria-invalid="true" @enderror>
                            @error('credit', 'close') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small class="muted">(why no credit)</small></span>
                            <input type="text" name="note" maxlength="300" value="{{ old('note') }}" @error('note', 'close') aria-invalid="true" @enderror>
                            @error('note', 'close') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn">Save</button>
                    </form>
                </aside>
            @endif
        @endcan
    </div>
@endsection
