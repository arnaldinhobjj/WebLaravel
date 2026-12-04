@extends('layouts.app')

@section('title', 'Budgets')

@php
    $money = fn (int $cents) => \App\Models\PurchaseOrder::money($cents);
    $canEdit = \Illuminate\Support\Facades\Gate::allows('budgets.edit');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Budgets <x-icon name="chart" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Each department’s purchase orders in {{ $year }}, by the requester’s department and the day they were approved. Used: <strong>{{ $money($totals['used']) }}</strong> of {{ $money($totals['budget']) }}.</p>
        </div>
        <form method="GET" action="{{ route('budgets.index') }}" class="page-head-actions" data-auto-submit>
            <label class="field-inline">
                <span>Year</span>
                <select name="year">
                    @foreach ($years as $choice)
                        <option value="{{ $choice }}" @selected($choice === $year)>{{ $choice }}</option>
                    @endforeach
                </select>
            </label>
            <noscript><button type="submit" class="btn">Show</button></noscript>
        </form>
    </div>

    <form method="POST" action="{{ route('budgets.update') }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="year" value="{{ $year }}">
        <div class="card table-scroll">
            <table class="access-table budget-table">
                <thead><tr><th>Department</th><th class="num">Budget</th><th class="num">Spent</th><th class="num">Committed</th><th class="num">Waiting</th><th class="num">Left</th><th>Used</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td><strong>{{ $row['department']->name }}</strong></td>
                            <td class="num">
                                @if ($canEdit)
                                    <input type="text" inputmode="decimal" name="amounts[{{ $row['department']->id }}]" maxlength="20" class="budget-input"
                                        value="{{ old('amounts.'.$row['department']->id, $row['budget'] ? number_format($row['budget']->amount_cents / 100, 2, '.', '') : '') }}"
                                        placeholder="No budget" aria-label="Budget for {{ $row['department']->name }}">
                                    @error('amounts.'.$row['department']->id) <p class="field-error">{{ $message }}</p> @enderror
                                @else
                                    {{ $row['budget'] ? $money($row['budget']->amount_cents) : '—' }}
                                @endif
                            </td>
                            <td class="num nowrap">{{ $money($row['usage']['spent']) }}</td>
                            <td class="num nowrap">{{ $money($row['usage']['committed']) }}</td>
                            <td class="num nowrap muted">{{ $money($row['usage']['waiting']) }}</td>
                            <td @class(['num', 'nowrap', 'text-danger' => $row['left'] !== null && $row['left'] < 0])>{{ $row['left'] === null ? '—' : $money($row['left']) }}</td>
                            <td>
                                @if ($row['share'] !== null)
                                    <span @class(['budget-bar', 'is-warning' => $row['share'] >= \App\Models\Budget::WARN_AT, 'is-over' => $row['share'] > 1]) title="{{ round($row['share'] * 100) }}% used">
                                        <span style="width: {{ min(100, round($row['share'] * 100)) }}%"></span>
                                    </span>
                                    <span class="small">{{ round($row['share'] * 100) }}%</span>
                                @else
                                    <span class="muted small">No budget</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @error('amounts') <p class="field-error">{{ $message }}</p> @enderror
        @if ($canEdit)
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Save budgets for {{ $year }}</button>
            </div>
        @endif
    </form>
    <p class="muted small">Spent: received orders. Committed: approved, not received yet. Waiting: submitted, not decided yet (not counted in Left).</p>
@endsection
