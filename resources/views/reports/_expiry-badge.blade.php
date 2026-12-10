{{-- How long until $date runs out, or how long ago it did. --}}
@php($daysLeft = (int) today()->diffInDays($date, false))
<span class="due-badge {{ $daysLeft < 0 ? 'is-overdue' : ($daysLeft <= 7 ? 'is-due-today' : '') }}">{{ match (true) { $daysLeft < -1 => 'Ran out '.abs($daysLeft).' days ago', $daysLeft === -1 => 'Ran out yesterday', $daysLeft === 0 => 'Today', $daysLeft === 1 => 'Tomorrow', default => 'In '.$daysLeft.' days' } }}</span>
