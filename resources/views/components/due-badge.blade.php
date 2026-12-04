@props(['ticket'])
@if ($ticket->due_on)
    <span {{ $attributes->merge(['class' => 'due-badge'.($ticket->isOverdue() ? ' is-overdue' : ($ticket->isDueToday() ? ' is-due-today' : ''))]) }}
          title="Due {{ $ticket->due_on->format('j M Y') }}">
        @if ($ticket->isOverdue())
            Overdue · {{ $ticket->due_on->format('j M') }}
        @elseif ($ticket->isDueToday())
            Due today
        @else
            Due {{ $ticket->due_on->format('j M') }}
        @endif
    </span>
@endif
