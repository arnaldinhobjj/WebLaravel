@php $dueState = \App\Models\Vehicle::dueState($date); @endphp
@if ($date === null)
    <span class="muted">—</span>
@elseif ($dueState === 'overdue')
    <span class="due-badge is-overdue">Overdue {{ $date->format('j M Y') }}</span>
@elseif ($dueState === 'soon')
    <span class="pill status-waiting">Due {{ $date->format('j M Y') }}</span>
@else
    {{ $date->format('j M Y') }}
@endif
