@switch($station->status())
    @case('failed') <span class="pill pill-fail">Failed check {{ $station->lastCheck->checked_on->format('j M') }}</span> @break
    @case('expired') <span class="pill pill-fail">Contents expired {{ $station->expires_on->format('j M Y') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not checked yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">{{ $station->isFlushed() ? 'Flush' : 'Check' }} overdue since {{ $station->nextCheckOn()->format('j M') }}</span> @break
    @case('due') <span class="due-badge">{{ $station->isFlushed() ? 'Flush' : 'Check' }} by {{ $station->nextCheckOn()->format('j M') }}</span> @break
    @case('expiring') <span class="due-badge">Contents expire {{ $station->expires_on->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $station->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">OK · checked {{ $station->lastCheck->checked_on->format('j M') }}</span>
@endswitch
