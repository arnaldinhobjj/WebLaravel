@extends('layouts.app')

@section('title', 'Out of hours')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Out of hours</h2>
            <p class="page-sub">Need to be on site before {{ \App\Models\AfterHoursRequest::OPENS_AT }}:00, after {{ \App\Models\AfterHoursRequest::CLOSES_AT }}:00 or at the weekend? Ask here, so security know who is in the building. If you’ll be alone, start lone working too.</p>
        </div>
    </div>

    @if ($approver)
        <nav class="tabs" aria-label="Out of hours">
            @foreach (\App\Http\Controllers\AfterHoursController::TABS as $key => $label)
                <a href="{{ route('after-hours.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $key === 'mine' ? 'Mine · ask' : $label }}@if ($key === 'pending' && $pendingCount > 0) <span class="tab-count">{{ $pendingCount }}</span>@endif</a>
            @endforeach
        </nav>
    @endif

    <div @class(['ticket-layout' => $tab === 'mine'])>
        <div>
            @if ($tab === 'tonight')
                <p class="muted">Approved, on site any time from now until {{ $tonightUntil->format('D j M, H:i') }}.</p>
            @endif
            @if ($requests->isEmpty())
                <div class="empty-state"><p><strong>{{ match ($tab) { 'tonight' => 'Nobody is booked in tonight.', 'pending' => 'Nothing waiting.', 'upcoming' => 'Nothing booked after tonight.', default => 'You haven’t asked for out-of-hours access yet.' } }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr>@if ($tab !== 'mine')<th>Who</th>@endif<th>When</th><th>Where</th><th>Why</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($requests as $item)
                                <tr id="request-{{ $item->id }}">
                                    @if ($tab !== 'mine')<td class="nowrap"><strong>{{ $item->user->name }}</strong></td>@endif
                                    <td class="nowrap">{{ $item->when() }}</td>
                                    <td>{{ $item->place() }}</td>
                                    <td class="wide-cell">{{ $item->reason }}</td>
                                    <td>
                                        <span @class(['pill', 'status-waiting' => $item->status === 'pending', 'pill-pass' => $item->status === 'approved', 'pill-fail' => $item->status === 'declined', 'status-closed' => $item->status === 'cancelled'])>{{ \App\Models\AfterHoursRequest::STATUSES[$item->status] }}</span>
                                        @if ($item->decidedBy && $item->status !== 'cancelled')
                                            <br><span class="muted small">{{ $item->decidedBy->name }}@if ($item->decision_note) · {{ $item->decision_note }}@endif</span>
                                        @endif
                                        @if ($tab === 'pending' && $item->user_id !== auth()->id())
                                            @php $bag = 'decide'.$item->id; @endphp
                                            <form method="POST" class="after-hours-decide">
                                                @csrf
                                                <input type="text" name="decision_note" maxlength="300" placeholder="Note (needed to decline)" aria-label="Note for {{ $item->user->name }}" value="{{ old('decision_note') && $errors->getBag($bag)->any() ? old('decision_note') : '' }}">
                                                @error('decision_note', $bag) <p class="field-error">{{ $message }}</p> @enderror
                                                <div class="after-hours-buttons">
                                                    <button type="submit" formaction="{{ route('after-hours.approve', $item) }}" class="btn btn-sm btn-primary">Approve</button>
                                                    <button type="submit" formaction="{{ route('after-hours.decline', $item) }}" class="btn btn-sm">Decline</button>
                                                </div>
                                            </form>
                                        @endif
                                        @if ($tab === 'mine' && in_array($item->status, ['pending', 'approved'], true) && $item->ends_at->isFuture())
                                            <form method="POST" action="{{ route('after-hours.cancel', $item) }}">@csrf<button type="submit" class="link-btn small">Cancel</button></form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($tab === 'mine' && auth()->user()->can('after_hours.create'))
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('after-hours.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Ask for access</h3>
                    <label class="field">
                        <span>From</span>
                        <input type="datetime-local" name="starts_at" required min="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('starts_at') }}" @error('starts_at', 'request') aria-invalid="true" @enderror>
                        @error('starts_at', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Until</span>
                        <input type="datetime-local" name="ends_at" required value="{{ old('ends_at') }}" @error('ends_at', 'request') aria-invalid="true" @enderror>
                        @error('ends_at', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id" required @error('building_id', 'request') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                        @error('building_id', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Area <small class="muted">(optional)</small></span>
                        <input type="text" name="area" maxlength="120" value="{{ old('area') }}" placeholder="e.g. Server room">
                    </label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="reason" maxlength="300" required value="{{ old('reason') }}" @error('reason', 'request') aria-invalid="true" @enderror>
                        @error('reason', 'request') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Send to security</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
