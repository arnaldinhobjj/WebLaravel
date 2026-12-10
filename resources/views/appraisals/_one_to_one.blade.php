@switch(\App\Models\OneToOne::oneToOneStatus($person))
    @case('none') <span class="muted">None yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Next was due {{ $person->lastOneToOne->next_on->format('j M Y') }}</span> @break
    @default
        {{ $person->lastOneToOne->held_on->format('j M Y') }}
        @if ($person->lastOneToOne->next_on) <div class="muted small">Next {{ $person->lastOneToOne->next_on->format('j M Y') }}</div> @endif
@endswitch
