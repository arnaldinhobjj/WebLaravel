@extends('layouts.app')

@section('title', 'Overtime')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Overtime <x-icon name="clock" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Claim extra hours you worked. Someone who approves overtime decides in their Approvals inbox, and you get a notification.</p>
        </div>
        @can('overtime.approve')
            <div class="page-head-actions">
                @if ($waiting)
                    <a href="{{ route('approvals.index') }}#overtime" class="btn">To approve <span class="tab-count">{{ $waiting }}</span></a>
                @endif
                <a href="{{ route('overtime.totals') }}" class="btn">Monthly totals</a>
            </div>
        @endcan
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">My claims</h3>
            @if ($claims->isEmpty())
                <div class="empty-state">
                    <x-icon name="clock" :size="28" />
                    <p><strong>No overtime claimed yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Day</th><th class="num">Hours</th><th>Rate</th><th>What for</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($claims as $claim)
                                <tr>
                                    <td class="nowrap">{{ $claim->worked_on->format('D j M Y') }}</td>
                                    <td class="num">{{ \App\Models\OvertimeClaim::formatHours($claim->hours) }}</td>
                                    <td class="nowrap">{{ $claim->rateLabel() }}</td>
                                    <td>{{ $claim->reason }}</td>
                                    <td>
                                        <span @class(['pill', 'status-waiting' => $claim->status === 'pending', 'status-resolved' => $claim->status === 'approved', 'pill-fail' => $claim->status === 'rejected', 'status-closed' => $claim->status === 'cancelled'])>{{ $claim->statusLabel() }}</span>
                                        @if ($claim->decidedBy) <span class="muted small">{{ $claim->decidedBy->name }}@if ($claim->decision_note): {{ $claim->decision_note }}@endif</span> @endif
                                    </td>
                                    <td>
                                        @if ($claim->canBeCancelledBy(auth()->user()))
                                            <form method="POST" action="{{ route('overtime.cancel', $claim) }}" data-confirm="Cancel this claim?">
                                                @csrf
                                                <button type="submit" class="link-btn danger small">Cancel</button>
                                            </form>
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

        @can('overtime.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('overtime.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Claim overtime</h3>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Day worked</span>
                            <input type="date" name="worked_on" required max="{{ today()->toDateString() }}" min="{{ today()->subDays(\App\Models\OvertimeClaim::CLAIM_WITHIN_DAYS)->toDateString() }}" value="{{ old('worked_on', today()->toDateString()) }}" @error('worked_on') aria-invalid="true" @enderror>
                            @error('worked_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Hours</span>
                            <input type="number" name="hours" step="0.25" min="0.25" max="{{ \App\Models\OvertimeClaim::MAX_HOURS_PER_DAY }}" required value="{{ old('hours') }}" @error('hours') aria-invalid="true" @enderror>
                            @error('hours') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="field">
                        <span>Rate</span>
                        <select name="rate" required>
                            @foreach (\App\Models\OvertimeClaim::RATES as $value => $label)
                                <option value="{{ $value }}" @selected(old('rate', '1.5') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="reason" maxlength="200" required value="{{ old('reason') }}" placeholder="e.g. Covered the night shift" @error('reason') aria-invalid="true" @enderror>
                        @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Claim</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
