{{-- When a maintenance task is next due, coloured by how close it is. --}}
@php $state = $task->state(); @endphp
<span @class(['pill', 'training-pill', 'pill-fail' => $state === 'overdue', 'status-in_progress' => $state === 'today' || $state === 'soon', 'status-closed' => $state === 'later'])>
    @switch($state)
        @case('overdue') Overdue · {{ $task->next_due_on->format('j M') }} @break
        @case('today') Due today @break
        @default Due {{ $task->next_due_on->format('j M Y') }}
    @endswitch
</span>
