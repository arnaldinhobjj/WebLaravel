@extends('layouts.app')

@section('title', 'Expenses')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Expenses <x-icon name="receipt" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Claim back money you spent for work. Claims of {{ \App\Models\PurchaseOrder::money(\App\Models\ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS) }} or more need a receipt. Someone who approves expenses decides in their Approvals inbox, and you get a notification.</p>
        </div>
        @can('expenses.approve')
            <div class="page-head-actions">
                @if ($waiting)
                    <a href="{{ route('approvals.index') }}#expenses" class="btn">To approve <span class="tab-count">{{ $waiting }}</span></a>
                @endif
                <a href="{{ route('expenses.totals') }}" class="btn">Monthly totals</a>
            </div>
        @endcan
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">My claims</h3>
            @if ($claims->isEmpty())
                <div class="empty-state">
                    <x-icon name="receipt" :size="28" />
                    <p><strong>No expenses claimed yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Day</th><th>What for</th><th>Category</th><th class="num">Amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($claims as $claim)
                                <tr>
                                    <td class="nowrap">{{ $claim->spent_on->format('D j M Y') }}</td>
                                    <td>
                                        <a href="{{ route('expenses.show', $claim) }}">{{ $claim->description }}</a>
                                        @if ($claim->merchant) <span class="muted small">· {{ $claim->merchant }}</span> @endif
                                    </td>
                                    <td class="nowrap">{{ $claim->categoryLabel() }}</td>
                                    <td class="num">{{ $claim->amount() }}</td>
                                    <td>
                                        @include('expenses._status')
                                        @if ($claim->status === 'pending' && $claim->isMissingReceipt($receiptCounts))
                                            <span class="pill pill-fail">Needs receipt</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $claims->links() }}
            @endif
        </div>

        @can('expenses.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('expenses.store') }}" enctype="multipart/form-data" class="card">
                    @csrf
                    <h3 class="sub-title">Claim an expense</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Day spent</span>
                            <input type="date" name="spent_on" required max="{{ today()->toDateString() }}" min="{{ today()->subDays(\App\Models\ExpenseClaim::CLAIM_WITHIN_DAYS)->toDateString() }}" value="{{ old('spent_on', today()->toDateString()) }}" @error('spent_on') aria-invalid="true" @enderror>
                            @error('spent_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Amount (£)</span>
                            <input type="number" name="amount" step="0.01" min="0.01" max="{{ \App\Models\ExpenseClaim::MAX_CENTS / 100 }}" required value="{{ old('amount') }}" @error('amount') aria-invalid="true" @enderror>
                            @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Category</span>
                        <select name="category" required @error('category') aria-invalid="true" @enderror>
                            @foreach (\Illuminate\Support\Arr::except(\App\Models\ExpenseClaim::CATEGORIES, 'mileage') as $value => $label)
                                <option value="{{ $value }}" @selected(old('category', 'travel') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('category') <p class="field-error">{{ $message }}</p> @enderror
                        <small class="muted">Driving your own car? <a href="{{ route('mileage.index') }}">Claim mileage</a> instead: it works out the HMRC rate.</small>
                    </label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="description" maxlength="200" required value="{{ old('description') }}" placeholder="e.g. Train to the Leeds site visit" @error('description') aria-invalid="true" @enderror>
                        @error('description') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Where <small>(optional)</small></span>
                        <input type="text" name="merchant" maxlength="120" value="{{ old('merchant') }}" placeholder="e.g. Northern Rail">
                    </label>
                    <label class="field">
                        <span>Receipt <small>(photo or PDF)</small></span>
                        <input type="file" name="receipt" accept="image/*,application/pdf" @error('receipt') aria-invalid="true" @enderror>
                        @error('receipt') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Claim</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
