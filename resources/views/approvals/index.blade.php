@extends('layouts.app')

@section('title', 'Approvals')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Approvals <x-icon name="inbox" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Everything waiting for your decision, oldest first. Things you asked for or logged yourself go to someone else.</p>
        </div>
    </div>

    @foreach ($covering as $away)
        <p class="notice" role="status">You’re deciding approvals for {{ $away->name }} while they’re away, until {{ $away->away_until->format('j M Y') }}.</p>
    @endforeach

    @if (collect([$orders, $invoices, $leave, $permits, $overtime, $expenses, $timesheets, $trainingRequests, $shiftSwaps, $purchaseRequests, $cardLines, $gifts])->every(fn ($group) => $group === null || $group->isEmpty()))
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>Nothing is waiting for you.</strong></p>
        </div>
    @endif

    @if ($orders !== null && $orders->isNotEmpty())
        <h3 class="sub-title">Purchase orders <span class="tab-count">{{ $orders->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Order</th><th>Supplier</th><th>Requested by</th><th>Waiting since</th><th>Budget</th><th class="num">Total</th></tr></thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php $check = $budgetChecks[$order->id]; @endphp
                        <tr>
                            <td><a href="{{ route('purchase-orders.show', $order) }}"><strong>#{{ $order->id }} {{ $order->title }}</strong></a></td>
                            <td>{{ $order->supplier?->name ?? '—' }}</td>
                            <td>{{ $order->requester?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $order->submitted_at?->diffForHumans() ?? '—' }}</td>
                            <td>
                                @if ($check === null)
                                    <span class="muted">—</span>
                                @elseif ($check['left_after'] < 0)
                                    <span class="pill pill-fail">{{ \App\Models\PurchaseOrder::money(-$check['left_after']) }} over</span>
                                @else
                                    <span class="muted small">{{ \App\Models\PurchaseOrder::money($check['left_after']) }} left after</span>
                                @endif
                            </td>
                            <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($order->total_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($invoices !== null && $invoices->isNotEmpty())
        <h3 class="sub-title">Invoices to approve for payment <span class="tab-count">{{ $invoices->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Invoice</th><th>Supplier</th><th>Order</th><th>Logged by</th><th>Due</th><th class="num">Amount</th></tr></thead>
                <tbody>
                    @foreach ($invoices as $invoice)
                        <tr>
                            <td><a href="{{ route('invoices.show', $invoice) }}"><strong>{{ $invoice->number }}</strong></a></td>
                            <td>{{ $invoice->supplier->name }}</td>
                            <td class="nowrap">
                                @if ($invoice->purchaseOrder) #{{ $invoice->purchase_order_id }} @else <span class="muted">None</span> @endif
                                @if ($invoice->matchProblems() !== []) <span class="pill pill-fail">Doesn’t match</span> @endif
                            </td>
                            <td>{{ $invoice->loggedBy?->name ?? '—' }}</td>
                            <td class="nowrap"><span @class(['due-badge', 'is-overdue' => $invoice->isOverdue()])>{{ $invoice->due_on->format('j M Y') }}</span></td>
                            <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($invoice->amount_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($leave !== null && $leave->isNotEmpty())
        <h3 class="sub-title">Leave <span class="tab-count">{{ $leave->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>When</th><th>Type</th><th class="num">Days</th><th>Asked</th></tr></thead>
                <tbody>
                    @foreach ($leave as $request)
                        <tr>
                            <td><a href="{{ route('leave.index', ['tab' => 'approve']) }}#leave-{{ $request->id }}"><strong>{{ $request->user->name }}</strong></a></td>
                            <td class="nowrap">{{ $request->period() }}</td>
                            <td>{{ $request->typeLabel() }}</td>
                            <td class="num">{{ $request->days }}</td>
                            <td class="nowrap">{{ $request->created_at->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($permits !== null && $permits->isNotEmpty())
        <h3 class="sub-title">Permits to work <span class="tab-count">{{ $permits->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Permit</th><th>Where</th><th>When</th><th>Asked by</th></tr></thead>
                <tbody>
                    @foreach ($permits as $permit)
                        <tr>
                            <td><a href="{{ route('permits.show', $permit) }}"><strong>{{ $permit->reference() }}</strong> {{ $permit->typeLabel() }}: {{ $permit->title }}</a></td>
                            <td>{{ $permit->place() }}</td>
                            <td class="nowrap">{{ $permit->starts_at->format('D j M, H:i') }}</td>
                            <td>{{ $permit->requester?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($overtime !== null && $overtime->isNotEmpty())
        <h3 class="sub-title" id="overtime">Overtime <span class="tab-count">{{ $overtime->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>Day</th><th class="num">Hours</th><th>Rate</th><th>What for</th><th></th></tr></thead>
                <tbody>
                    @foreach ($overtime as $claim)
                        <tr id="overtime-{{ $claim->id }}">
                            <td class="nowrap"><strong>{{ $claim->user->name }}</strong></td>
                            <td class="nowrap">{{ $claim->worked_on->format('D j M') }}</td>
                            <td class="num">{{ \App\Models\OvertimeClaim::formatHours($claim->hours) }}</td>
                            <td class="nowrap">{{ $claim->rateLabel() }}</td>
                            <td>{{ $claim->reason }}</td>
                            <td class="nowrap">
                                <span class="row-actions">
                                    <form method="POST" action="{{ route('overtime.decide', $claim) }}">
                                        @csrf
                                        <input type="hidden" name="decision" value="approve">
                                        <button type="submit" class="btn btn-sm btn-primary"><x-icon name="check" :size="14" /> Approve</button>
                                    </form>
                                    <details class="action-done">
                                        <summary class="link-btn danger small">Reject</summary>
                                        <form method="POST" action="{{ route('overtime.decide', $claim) }}" class="action-done-form">
                                            @csrf
                                            <input type="hidden" name="decision" value="reject">
                                            <label class="field">
                                                <span>Why</span>
                                                <input type="text" name="decision_note" maxlength="200" required placeholder="e.g. Not agreed in advance">
                                            </label>
                                            <button type="submit" class="btn btn-sm">Reject</button>
                                        </form>
                                    </details>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($expenses !== null && $expenses->isNotEmpty())
        <h3 class="sub-title" id="expenses">Expenses <span class="tab-count">{{ $expenses->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>Day</th><th>What for</th><th class="num">Amount</th><th>Receipt</th><th></th></tr></thead>
                <tbody>
                    @foreach ($expenses as $claim)
                        <tr id="expense-{{ $claim->id }}">
                            <td class="nowrap"><strong>{{ $claim->user->name }}</strong></td>
                            <td class="nowrap">{{ $claim->spent_on->format('D j M') }}</td>
                            <td><a href="{{ route('expenses.show', $claim) }}">{{ $claim->description }}</a> <span class="muted small">· {{ $claim->categoryLabel() }}</span></td>
                            <td class="num">{{ $claim->amount() }}</td>
                            <td class="nowrap">
                                @if ($claim->isMissingReceipt($receiptCounts))
                                    <span class="pill pill-fail">Missing</span>
                                @else
                                    {{ ($receiptCounts[$claim->id] ?? 0) > 0 ? 'Attached' : 'Not needed' }}
                                @endif
                            </td>
                            <td class="nowrap">
                                <span class="row-actions">
                                    @unless ($claim->isMissingReceipt($receiptCounts))
                                        <form method="POST" action="{{ route('expenses.decide', $claim) }}">
                                            @csrf
                                            <input type="hidden" name="decision" value="approve">
                                            <button type="submit" class="btn btn-sm btn-primary"><x-icon name="check" :size="14" /> Approve</button>
                                        </form>
                                    @endunless
                                    <details class="action-done">
                                        <summary class="link-btn danger small">Reject</summary>
                                        <form method="POST" action="{{ route('expenses.decide', $claim) }}" class="action-done-form">
                                            @csrf
                                            <input type="hidden" name="decision" value="reject">
                                            <label class="field">
                                                <span>Why</span>
                                                <input type="text" name="decision_note" maxlength="200" required placeholder="e.g. Not a work expense">
                                            </label>
                                            <button type="submit" class="btn btn-sm">Reject</button>
                                        </form>
                                    </details>
                                </span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($timesheets !== null && $timesheets->isNotEmpty())
        <h3 class="sub-title" id="timesheets">Timesheets <span class="tab-count">{{ $timesheets->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>Week</th><th class="num">Hours</th><th>Submitted</th><th></th></tr></thead>
                <tbody>
                    @foreach ($timesheets as $timesheet)
                        <tr id="timesheet-{{ $timesheet->id }}">
                            <td>{{ $timesheet->user?->name ?? '—' }}</td>
                            <td class="nowrap">w/c {{ $timesheet->week_starts_on->format('j M Y') }}</td>
                            <td class="num">{{ rtrim(rtrim(number_format($timesheet->totalHours(), 2), '0'), '.') }}</td>
                            <td class="nowrap">{{ $timesheet->submitted_at?->diffForHumans() ?? '—' }}</td>
                            <td><a href="{{ route('timesheets.show', $timesheet) }}" class="btn btn-sm">Review</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($trainingRequests !== null && $trainingRequests->isNotEmpty())
        <h3 class="sub-title" id="training-requests">Training requests <span class="tab-count">{{ $trainingRequests->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>Training</th><th class="num">Cost</th><th>Wanted by</th><th>Asked</th><th></th></tr></thead>
                <tbody>
                    @foreach ($trainingRequests as $trainingRequest)
                        <tr id="training-request-{{ $trainingRequest->id }}">
                            <td>{{ $trainingRequest->user?->name ?? '—' }}</td>
                            <td class="wide-cell">{{ $trainingRequest->name() }}</td>
                            <td class="num nowrap">{{ $trainingRequest->cost !== null ? '£'.number_format((float) $trainingRequest->cost, 2) : '—' }}</td>
                            <td class="nowrap">{{ $trainingRequest->wanted_by?->format('j M Y') ?? '—' }}</td>
                            <td class="nowrap">{{ $trainingRequest->created_at->diffForHumans() }}</td>
                            <td><a href="{{ route('training-requests.show', $trainingRequest) }}" class="btn btn-sm">Decide</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($shiftSwaps !== null && $shiftSwaps->isNotEmpty())
        <h3 class="sub-title" id="shift-swaps">Shift swaps <span class="tab-count">{{ $shiftSwaps->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Shift</th><th>From</th><th>To</th><th></th></tr></thead>
                <tbody>
                    @foreach ($shiftSwaps as $swap)
                        <tr id="shift-swap-{{ $swap->id }}">
                            <td class="nowrap">{{ $swap->shift?->starts_at->format('D j M') }} · {{ $swap->shift?->timeRange() }}</td>
                            <td>{{ $swap->from?->name ?? '—' }}</td>
                            <td>{{ $swap->takenBy?->name ?? '—' }}</td>
                            <td><a href="{{ route('shift-swaps.index', ['tab' => 'approve']) }}#swap-{{ $swap->id }}" class="btn btn-sm">Decide</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($purchaseRequests !== null && $purchaseRequests->isNotEmpty())
        <h3 class="sub-title" id="purchase-requests">Purchase requests <span class="tab-count">{{ $purchaseRequests->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>What</th><th class="num">Estimate</th><th>Needed by</th><th>Asked</th><th></th></tr></thead>
                <tbody>
                    @foreach ($purchaseRequests as $purchaseRequest)
                        <tr id="purchase-request-{{ $purchaseRequest->id }}">
                            <td>{{ $purchaseRequest->requestedBy?->name ?? '—' }}</td>
                            <td class="wide-cell">{{ $purchaseRequest->quantity }} × {{ $purchaseRequest->item }}</td>
                            <td class="num nowrap">{{ $purchaseRequest->estimate_cents !== null ? \App\Models\PurchaseOrder::money($purchaseRequest->estimate_cents) : '—' }}</td>
                            <td class="nowrap">{{ $purchaseRequest->needed_by?->format('j M Y') ?? '—' }}</td>
                            <td class="nowrap">{{ $purchaseRequest->created_at->diffForHumans() }}</td>
                            <td><a href="{{ route('purchase-requests.show', $purchaseRequest) }}" class="btn btn-sm">Decide</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($cardLines !== null && $cardLines->isNotEmpty())
        <h3 class="sub-title" id="card-lines">Company card payments <span class="tab-count">{{ $cardLines->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Card holder</th><th>Spent</th><th>Where</th><th>What for</th><th class="num">Amount</th><th></th></tr></thead>
                <tbody>
                    @foreach ($cardLines as $line)
                        <tr id="card-line-{{ $line->id }}">
                            <td>{{ $line->card?->holder?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $line->spent_on->format('j M Y') }}</td>
                            <td>{{ $line->merchant }}</td>
                            <td class="wide-cell">{{ $line->purpose }}</td>
                            <td class="num nowrap">{{ \App\Models\PurchaseOrder::money($line->amount_cents) }}</td>
                            <td><a href="{{ route('company-cards.lines.show', $line) }}" class="btn btn-sm">Decide</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($gifts !== null && $gifts->isNotEmpty())
        <h3 class="sub-title" id="gifts">Gifts and hospitality <span class="tab-count">{{ $gifts->count() }}</span></h3>
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Who</th><th>When</th><th>What</th><th>From or to</th><th class="num">Value</th><th></th></tr></thead>
                <tbody>
                    @foreach ($gifts as $gift)
                        <tr id="gift-{{ $gift->id }}">
                            <td>{{ $gift->user?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $gift->occurred_on->format('j M Y') }}</td>
                            <td class="wide-cell">{{ $gift->kindLabel() }}: {{ $gift->description }}</td>
                            <td>{{ $gift->counterparty }}</td>
                            <td class="num nowrap">{{ $gift->value_cents !== null ? \App\Models\PurchaseOrder::money($gift->value_cents) : '—' }}</td>
                            <td><a href="{{ route('gifts.show', $gift) }}" class="btn btn-sm">Decide</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
