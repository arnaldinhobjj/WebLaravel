@php $state = $substance->reviewState(); @endphp
@if ($substance->reviewed_on === null)
    <span class="pill pill-fail">Never reviewed</span>
@else
    {{ $substance->reviewDueOn()->format('j M Y') }}
    @if ($state === 'overdue') <span class="pill pill-fail">Overdue</span> @elseif ($state === 'soon') <span class="pill status-waiting">Due</span> @endif
@endif
