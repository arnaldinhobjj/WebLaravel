@switch($light->status())
    @case('failed') <span class="pill pill-fail">Failed {{ $light->standingFailure()->kind === 'annual' ? 'annual test ' : '' }}{{ $light->standingFailure()->tested_on->format('j M') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not tested yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">{{ $light->nextTestKind() === 'annual' ? 'Annual test' : 'Monthly test' }} overdue since {{ $light->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">{{ $light->nextTestKind() === 'annual' ? 'Annual test' : 'Test' }} by {{ $light->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $light->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · next {{ $light->nextDueOn()->format('j M Y') }}</span>
@endswitch
