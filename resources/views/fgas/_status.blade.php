@switch($unit->status())
    @case('leak') <span class="pill pill-fail">Leak · re-check by {{ $unit->nextDueOn()->format('j M Y') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not checked yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Check overdue since {{ $unit->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Check by {{ $unit->nextDueOn()->format('j M Y') }}</span> @break
    @case('exempt') <span class="pill status-closed">Under 5 t · no checks needed</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $unit->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $unit->nextDueOn()->format('j M Y') }}</span>
@endswitch
@if ($unit->retired_on === null && $unit->needsLeakDetection()) <span class="due-badge is-overdue">Needs leak detection</span> @endif
