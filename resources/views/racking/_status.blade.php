@switch($run->status())
    @case('red') <span class="pill pill-fail">Do not use · red damage</span> @break
    @case('amber') <span class="due-badge">Amber damage to repair</span> @break
    @case('never') <span class="due-badge is-overdue">Not inspected yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Inspection overdue</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $run->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">OK · next check {{ $run->internalDueOn()->format('j M Y') }}</span>
@endswitch
