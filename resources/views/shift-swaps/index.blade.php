@extends('layouts.app')

@section('title', 'Shift swaps')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Shift swaps</h2>
            <p class="page-sub">Offer one of your shifts to a colleague or to anyone. Once someone takes it, a rota planner approves the swap and the shift becomes theirs.</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Shift swaps">
        @foreach (\App\Http\Controllers\ShiftSwapController::TABS as $key => $label)
            @if ($key !== 'approve' || $mayApprove)
                <a href="{{ route('shift-swaps.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endif
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            @if ($swaps->isEmpty())
                <div class="empty-state"><p><strong>{{ match ($tab) { 'offers' => 'No shifts up for grabs right now.', 'approve' => 'No swaps waiting for approval.', default => 'You haven’t offered or taken any shifts lately.' } }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Shift</th><th>From</th><th>To</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($swaps as $swap)
                                <tr id="swap-{{ $swap->id }}">
                                    <td class="nowrap">{{ $swap->shift?->starts_at->format('D j M') }} · {{ $swap->shift?->timeRange() }} @if ($swap->shift?->position) <div class="muted small">{{ $swap->shift->position }}</div> @endif</td>
                                    <td>{{ $swap->from->name }} @if ($swap->reason) <div class="muted small">{{ $swap->reason }}</div> @endif</td>
                                    <td>{{ $swap->takenBy?->name ?? $swap->offeredTo?->name ?? 'Anyone' }}</td>
                                    <td class="nowrap">
                                        <span @class(['pill', 'pill-pass' => $swap->status === 'approved', 'pill-fail' => $swap->status === 'declined', 'status-closed' => $swap->status === 'cancelled'])>{{ \App\Models\ShiftSwap::STATUSES[$swap->status] }}</span>
                                        @if ($swap->decision_note) <div class="muted small">{{ $swap->decision_note }}</div> @endif
                                    </td>
                                    <td>
                                        @if ($tab === 'offers' && $swap->canBeTakenBy(\App\Support\CurrentUser::get()))
                                            <form method="POST" action="{{ route('shift-swaps.take', $swap) }}" class="inline-form">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary">Take it</button>
                                            </form>
                                        @elseif ($tab === 'approve')
                                            <form method="POST" action="{{ route('shift-swaps.decide', $swap) }}" class="inline-form">
                                                @csrf
                                                @error('decision', 'decision'.$swap->id) <p class="field-error">{{ $message }}</p> @enderror
                                                @error('shift_id', 'decision'.$swap->id) <p class="field-error">{{ $message }}</p> @enderror
                                                <input type="text" name="decision_note" maxlength="300" placeholder="Reason (needed to decline)" aria-label="Reason" value="{{ $errors->hasBag('decision'.$swap->id) ? old('decision_note') : '' }}">
                                                @error('decision_note', 'decision'.$swap->id) <p class="field-error">{{ $message }}</p> @enderror
                                                <button type="submit" name="decision" value="approved" class="btn btn-sm btn-primary">Approve</button>
                                                <button type="submit" name="decision" value="declined" class="btn btn-sm">Decline</button>
                                            </form>
                                        @elseif ($tab === 'mine' && $swap->from_user_id === \App\Support\CurrentUser::get()->id && in_array($swap->status, \App\Models\ShiftSwap::OPEN, true))
                                            <form method="POST" action="{{ route('shift-swaps.cancel', $swap) }}" class="inline-form" data-confirm="Withdraw this offer? The shift stays yours.">
                                                @csrf
                                                <button type="submit" class="link-btn">Withdraw</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @error('shift_id', 'take') <p class="field-error">{{ $message }}</p> @enderror
        </div>
        <aside class="ticket-sidebar">
            <form method="POST" action="{{ route('shift-swaps.store') }}" class="card">
                @csrf
                <h3 class="sub-title">Offer a shift</h3>
                @if ($myShifts->isEmpty())
                    <p class="muted">You have no shifts in the next {{ \App\Models\ShiftSwap::OFFER_DAYS }} days to offer.</p>
                @else
                    <label class="field">
                        <span>Shift</span>
                        <select name="shift_id" required @error('shift_id', 'offer') aria-invalid="true" @enderror>
                            @foreach ($myShifts as $shift)
                                <option value="{{ $shift->id }}" @selected((int) old('shift_id') === $shift->id)>{{ $shift->starts_at->format('D j M') }} · {{ $shift->timeRange() }}</option>
                            @endforeach
                        </select>
                        @error('shift_id', 'offer') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>To</span>
                        <select name="offered_to_id">
                            <option value="">Anyone</option>
                            @foreach ($colleagues as $colleague)
                                <option value="{{ $colleague->id }}" @selected((int) old('offered_to_id') === $colleague->id)>{{ $colleague->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Why <small class="muted">(optional)</small></span>
                        <input type="text" name="reason" maxlength="300" value="{{ old('reason') }}">
                    </label>
                    <button type="submit" class="btn btn-primary">Offer it</button>
                @endif
            </form>
        </aside>
    </div>
@endsection
