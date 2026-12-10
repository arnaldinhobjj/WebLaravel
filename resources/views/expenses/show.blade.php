@extends('layouts.app')

@section('title', 'Expense claim')

@section('content')
    @php $me = auth()->user(); @endphp
    <a href="{{ $claim->user_id === $me->id ? route('expenses.index') : route('approvals.index').'#expenses' }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $claim->user_id === $me->id ? 'Expenses' : 'Approvals' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $claim->amount() }} · {{ $claim->description }}</h2>
            <p class="page-sub">{{ $claim->categoryLabel() }} · @include('expenses._status')</p>
        </div>
    </div>

    @if ($claim->status === 'pending' && $claim->isMissingReceipt([$claim->id => $receipts->count()]))
        <p class="notice notice-warning">Claims of {{ \App\Models\PurchaseOrder::money(\App\Models\ExpenseClaim::RECEIPT_NEEDED_FROM_CENTS) }} or more need a receipt before they can be approved.</p>
    @endif

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="profile-facts">
                    <dt>Claimed by</dt><dd>{{ $claim->user->name }} on {{ $claim->created_at->format('j M Y') }}</dd>
                    <dt>{{ $claim->category === 'mileage' ? 'Travelled on' : 'Spent on' }}</dt><dd>{{ $claim->spent_on->format('D j M Y') }}</dd>
                    @if ($journey = $claim->mileageJourney)
                        <dt>Journey</dt><dd>{{ $journey->route() }} · {{ $journey->purpose }}</dd>
                        <dt>Miles</dt><dd>{{ \App\Models\MileageJourney::miles($journey->miles) }} by {{ mb_strtolower(\App\Models\MileageJourney::VEHICLES[$journey->vehicle] ?? $journey->vehicle) }} · {{ $journey->breakdown() }}</dd>
                    @endif
                    @if ($claim->merchant)
                        <dt>Where</dt><dd>{{ $claim->merchant }}</dd>
                    @endif
                    @if ($claim->decided_at)
                        <dt>{{ $claim->status === 'rejected' ? 'Rejected' : 'Approved' }}</dt><dd>by {{ $claim->decidedBy?->name ?? 'someone' }} on {{ $claim->decided_at->format('j M Y, H:i') }}{{ $claim->decision_note ? ' · '.$claim->decision_note : '' }}</dd>
                    @endif
                </dl>
            </div>
            <x-attachments type="expense" :id="$claim->id" :files="$receipts" title="Receipts" class="attachments-spaced" />
        </div>

        <aside class="ticket-sidebar">
            @if ($claim->canBeDecidedBy($me))
                <form method="POST" action="{{ route('expenses.decide', $claim) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Decide</h3>
                    <label class="field">
                        <span>Note <small>(needed to reject)</small></span>
                        <input type="text" name="decision_note" maxlength="200" value="{{ old('decision_note') }}" @error('decision_note') aria-invalid="true" @enderror>
                        @error('decision_note') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    @error('decision') <p class="field-error">{{ $message }}</p> @enderror
                    <div class="form-actions">
                        <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-ghost-danger">Reject</button>
                    </div>
                </form>
            @endif
            @if ($claim->canBeCancelledBy($me))
                <form method="POST" action="{{ route('expenses.cancel', $claim) }}" class="card" data-confirm="Cancel this claim?">
                    @csrf
                    <p class="muted">Changed your mind, or got something wrong? Cancel it and claim again.</p>
                    <button type="submit" class="btn btn-ghost-danger">Cancel claim</button>
                </form>
            @endif
        </aside>
    </div>
@endsection
