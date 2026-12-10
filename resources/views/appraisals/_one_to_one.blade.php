@php($nextOneToOne = \App\Models\OneToOne::nextOneToOneOn($person))
@switch(\App\Models\OneToOne::oneToOneStatus($person))
    @case('none') <span class="muted">None yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Next was due {{ $nextOneToOne->format('j M Y') }}</span> @break
    @default
        @if ($person->lastOneToOne) {{ $person->lastOneToOne->held_on->format('j M Y') }} @else <span class="muted">None yet</span> @endif
        @if ($nextOneToOne) <div class="muted small">Next {{ $nextOneToOne->format('j M Y') }}</div> @endif
@endswitch
