{{-- What a penalty charge costs: paid, or due with any discount or deadline. Expects $charge. --}}
@if ($charge->status === 'paid')
    {{ \App\Models\PurchaseOrder::money((int) $charge->paid_cents) }} <div class="muted small">paid {{ $charge->paid_on?->format('j M') }}</div>
@else
    {{ \App\Models\PurchaseOrder::money($charge->amountDueCents()) }}
    @if ($charge->hasDiscount() && $charge->isOpen())
        <div @class(['small', 'due-badge is-overdue' => $charge->discountEndingSoon(), 'muted' => ! $charge->discountEndingSoon()])>discount until {{ $charge->discount_until->format('j M') }}</div>
    @elseif ($charge->isOverdue())
        <div class="due-badge is-overdue">due {{ $charge->due_on->format('j M') }}</div>
    @elseif ($charge->due_on && $charge->isOpen())
        <div class="muted small">due {{ $charge->due_on->format('j M') }}</div>
    @endif
@endif
