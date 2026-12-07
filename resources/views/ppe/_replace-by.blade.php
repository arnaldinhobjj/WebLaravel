@php $state = $issue->replacementState(); @endphp
@if ($issue->replace_by === null)
    <span class="muted">—</span>
@elseif ($state === 'overdue')
    <span class="due-badge is-overdue">Overdue {{ $issue->replace_by->format('j M Y') }}</span>
@elseif ($state === 'soon')
    <span class="pill status-waiting">Due {{ $issue->replace_by->format('j M Y') }}</span>
@else
    {{ $issue->replace_by->format('j M Y') }}
@endif
