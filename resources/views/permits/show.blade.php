@extends('layouts.app')

@section('title', $permit->reference())

@section('content')
    <a href="{{ route('permits.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Permits to work</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $permit->reference() }} {{ $permit->title }}</h2>
            <p class="page-sub">{{ $permit->typeLabel() }} · @include('permits._status')</p>
        </div>
    </div>

    @if ($permit->isOverrun())
        <p class="notice notice-warning">This permit ended {{ $permit->ends_at->diffForHumans() }} and hasn’t been closed. Check the area and close it, or stop the work.</p>
    @elseif ($permit->status === 'requested')
        <p class="notice">Waiting for approval. The work can’t start yet.</p>
    @endif

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="profile-facts">
                    <dt>Where</dt><dd>{{ $permit->place() }}</dd>
                    <dt>When</dt><dd>{{ $permit->starts_at->format('D j M Y, H:i') }} – {{ $permit->ends_at->format($permit->ends_at->isSameDay($permit->starts_at) ? 'H:i' : 'D j M Y, H:i') }}</dd>
                    <dt>Done by</dt><dd>{{ $permit->done_by }}</dd>
                    <dt>Asked by</dt><dd>{{ $permit->requester?->name ?? '—' }} on {{ $permit->created_at->format('j M Y') }}</dd>
                    @if ($permit->decided_at)
                        <dt>{{ $permit->status === 'rejected' ? 'Rejected' : 'Approved' }}</dt><dd>by {{ $permit->decider?->name ?? 'someone' }} on {{ $permit->decided_at->format('j M Y, H:i') }}{{ $permit->decision_note ? ' · '.$permit->decision_note : '' }}</dd>
                    @endif
                    @if ($permit->closed_at)
                        <dt>{{ $permit->status === 'cancelled' ? 'Cancelled' : 'Closed' }}</dt><dd>by {{ $permit->closer?->name ?? 'someone' }} on {{ $permit->closed_at->format('j M Y, H:i') }}{{ $permit->close_note ? ' · '.$permit->close_note : '' }}</dd>
                    @endif
                </dl>
            </div>
            <h3 class="sub-title">Precautions</h3>
            <div class="card">
                <ul class="plain-list permit-check-list">
                    @foreach ($permit->checks as $check)
                        <li><x-icon name="check" :size="16" /> {{ $check }}</li>
                    @endforeach
                </ul>
                @if ($permit->extra_precautions)
                    <p>{!! nl2br(e($permit->extra_precautions)) !!}</p>
                @endif
            </div>
        </div>

        <aside class="ticket-sidebar">
            @if ($permit->canBeDecidedBy($me))
                <form method="POST" action="{{ route('permits.decide', $permit) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Decide</h3>
                    <label class="field">
                        <span>Note <small>(needed to reject)</small></span>
                        <input type="text" name="decision_note" maxlength="300" value="{{ old('decision_note') }}" @error('decision_note') aria-invalid="true" @enderror>
                        @error('decision_note') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @error('decision') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="form-actions">
                        <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-ghost-danger">Reject</button>
                    </div>
                </form>
            @elseif ($permit->status === 'requested' && $permit->requested_by_id === $me->id)
                <p class="muted">You asked for this permit, so someone else has to approve it.</p>
            @endif
            @if ($permit->canBeClosedBy($me))
                <form method="POST" action="{{ route('permits.close', $permit) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Close it out</h3>
                    <label class="check"><input type="checkbox" name="area_safe" value="1"> The work is finished and the area is safe and tidy</label>
                    @error('area_safe') <p class="field-error">{{ $message }}</p> @enderror
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="close_note" maxlength="300" value="{{ old('close_note') }}" placeholder="e.g. Fire watch done, detectors back on">
                    </label>
                    <button type="submit" class="btn btn-primary">Close permit</button>
                </form>
            @endif
            @if ($permit->canBeCancelledBy($me))
                <form method="POST" action="{{ route('permits.cancel', $permit) }}" data-confirm="Cancel {{ $permit->reference() }}?">
                    @csrf
                    <p><button type="submit" class="link-btn danger">Cancel this permit</button></p>
                </form>
            @endif
        </aside>
    </div>
@endsection
