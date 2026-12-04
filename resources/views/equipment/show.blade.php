@extends('layouts.app')

@section('title', $equipment->label())

@section('content')
    <a href="{{ route('equipment.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Equipment</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $equipment->name }}</h2>
            <p class="page-sub">{{ $equipment->asset_tag }} · {{ $equipment->categoryLabel() }} · @include('equipment._status')</p>
        </div>
        <div class="page-head-actions">
            @if ($equipment->status !== 'retired')
                @can('work_orders.create')
                    <a href="{{ route('work-orders.create', ['equipment' => $equipment->id]) }}" class="btn"><x-icon name="wrench" :size="16" /> Report a fault</a>
                @endcan
                @can('maintenance.create')
                    <a href="{{ route('maintenance.create', ['equipment' => $equipment->id]) }}" class="btn"><x-icon name="clock" :size="16" /> Schedule maintenance</a>
                @endcan
            @endif
            @can('equipment.edit')
                <a href="{{ route('equipment.edit', $equipment) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    @if ($equipment->warrantyEndsSoon())
        <p class="notice notice-warning">The warranty runs out on {{ $equipment->warranty_ends_on->format('j M Y') }}. Report any faults before then.</p>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($workOrders !== null)
                <h3 class="sub-title">Work orders</h3>
                @if ($workOrders->isEmpty())
                    <p class="muted">No work orders for this yet.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Work order</th><th>Status</th><th>Assigned to</th><th>Raised</th></tr></thead>
                            <tbody>
                                @foreach ($workOrders as $order)
                                    <tr>
                                        <td><a href="{{ route('work-orders.show', $order) }}">#{{ $order->id }} {{ $order->title }}</a></td>
                                        <td>{{ \App\Models\WorkOrder::STATUSES[$order->status] ?? $order->status }}</td>
                                        <td>{{ $order->assignee?->name ?? '—' }}</td>
                                        <td class="nowrap">{{ $order->created_at->format('j M Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
            @if ($tasks !== null && $tasks->isNotEmpty())
                <h3 class="sub-title">Maintenance</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Task</th><th>Every</th><th>Next due</th><th>Assigned to</th></tr></thead>
                        <tbody>
                            @foreach ($tasks as $task)
                                <tr>
                                    <td><a href="{{ route('maintenance.show', $task) }}">{{ $task->name }}</a></td>
                                    <td>{{ $task->every_days }} {{ str('day')->plural($task->every_days) }}</td>
                                    <td class="nowrap">{{ $task->next_due_on->format('j M Y') }}</td>
                                    <td>{{ $task->assignee?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($loans->isNotEmpty())
                <h3 class="sub-title">Loans</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Who</th><th>Out</th><th>Back</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($loans as $loan)
                                <tr>
                                    <td>{{ $loan->borrower->name }}</td>
                                    <td class="nowrap">{{ $loan->created_at->format('j M Y') }}<br><small class="muted">by {{ $loan->lender?->name ?? 'someone' }}</small></td>
                                    <td class="nowrap">
                                        @if ($loan->returned_at)
                                            {{ $loan->returned_at->format('j M Y') }}<br><small class="muted">to {{ $loan->receiver?->name ?? 'someone' }}</small>
                                        @elseif ($loan->due_back_on)
                                            <span @class(['due-badge', 'is-overdue' => $loan->isOverdue()])>Due {{ $loan->due_back_on->format('j M Y') }}</span>
                                        @else
                                            <span class="muted">Still out</span>
                                        @endif
                                    </td>
                                    <td>{{ collect([$loan->purpose, $loan->return_note ? 'Back: '.$loan->return_note : null])->filter()->implode(' · ') ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($equipment->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($equipment->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($equipment->currentLoan)
                <div class="card">
                    <h3 class="sub-title">On loan</h3>
                    <p>With <strong>{{ $equipment->currentLoan->borrower->name }}</strong> since {{ $equipment->currentLoan->created_at->format('j M Y') }}{{ $equipment->currentLoan->purpose ? ' for '.$equipment->currentLoan->purpose : '' }}.</p>
                    @if ($equipment->currentLoan->due_back_on)
                        <p><span @class(['due-badge', 'is-overdue' => $equipment->currentLoan->isOverdue()])>{{ $equipment->currentLoan->isOverdue() ? 'Overdue since' : 'Due back' }} {{ $equipment->currentLoan->due_back_on->format('j M Y') }}</span></p>
                    @endif
                    @can('equipment.lend')
                        <form method="POST" action="{{ route('equipment.take-back', $equipment) }}">
                            @csrf
                            <label class="check"><input type="hidden" name="needs_repair" value="0"><input type="checkbox" name="needs_repair" value="1" @checked(old('needs_repair'))> It came back broken</label>
                            <label class="field">
                                <span>Note <small>(needed if it is broken)</small></span>
                                <input type="text" name="return_note" maxlength="200" value="{{ old('return_note') }}" @error('return_note') aria-invalid="true" @enderror>
                            </label>
                            @error('return_note') <p class="field-error">{{ $message }}</p> @enderror
                            <button type="submit" class="btn btn-primary">Take it back</button>
                        </form>
                    @endcan
                </div>
            @elseif ($people !== null)
                <form method="POST" action="{{ route('equipment.lend', $equipment) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Lend it out</h3>
                    <label class="field">
                        <span>To</span>
                        <select name="user_id" required @error('user_id') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Back by <small>(optional)</small></span>
                        <input type="date" name="due_back_on" value="{{ old('due_back_on') }}" @error('due_back_on') aria-invalid="true" @enderror>
                        @error('due_back_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What for <small>(optional)</small></span>
                        <input type="text" name="purpose" maxlength="200" value="{{ old('purpose') }}" placeholder="e.g. Fitting shelves in aisle 4">
                    </label>
                    <button type="submit" class="btn btn-primary">Lend</button>
                </form>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Serial</dt><dd>{{ $equipment->serial ?? '—' }}</dd>
                    <dt>Where</dt><dd>
                        @if ($equipment->building)
                            @can('buildings.view')<a href="{{ route('buildings.show', $equipment->building) }}">{{ $equipment->building->label() }}</a>@else{{ $equipment->building->label() }}@endcan{{ $equipment->location ? ' · '.$equipment->location : '' }}
                        @else
                            {{ $equipment->location ?? '—' }}
                        @endif
                    </dd>
                    <dt>With</dt><dd>{{ $equipment->assignedTo?->name ?? '—' }}</dd>
                    <dt>Supplier</dt><dd>@if ($equipment->supplier)@can('suppliers.view')<a href="{{ route('suppliers.show', $equipment->supplier) }}">{{ $equipment->supplier->name }}</a>@else{{ $equipment->supplier->name }}@endcan @else — @endif</dd>
                    <dt>Bought</dt><dd>{{ $equipment->purchased_on?->format('j M Y') ?? '—' }}{{ $equipment->purchase_cost_cents !== null ? ' · '.\App\Models\PurchaseOrder::money($equipment->purchase_cost_cents) : '' }}</dd>
                    <dt>Warranty</dt><dd>{{ $equipment->warranty_ends_on ? ($equipment->isUnderWarranty() ? 'Until ' : 'Ended ').$equipment->warranty_ends_on->format('j M Y') : '—' }}</dd>
                </dl>
            </div>
            @can('equipment.delete')
                <form method="POST" action="{{ route('equipment.destroy', $equipment) }}" data-confirm="Remove {{ $equipment->label() }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this equipment</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
