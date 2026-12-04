{{-- When a work order is due, red once it is late. --}}
@if ($order->due_on)
    <span @class(['due-badge', 'is-overdue' => $order->isOverdue(), 'is-due-today' => $order->isActive() && $order->due_on->isToday()])>{{ $order->isOverdue() ? 'Late · ' : '' }}{{ $order->due_on->isToday() ? 'Today' : $order->due_on->format('j M Y') }}</span>
@else
    <span class="muted">—</span>
@endif
