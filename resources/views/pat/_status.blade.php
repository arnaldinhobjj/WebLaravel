@switch($appliance->status())
    @case('failed') <span class="pill pill-fail">Failed · don’t use</span> @break
    @case('overdue') <span class="due-badge is-overdue">{{ $appliance->lastTest ? 'Overdue since '.$appliance->nextDueOn()->format('j M Y') : 'Never tested' }}</span> @break
    @case('due') <span class="due-badge">Due {{ $appliance->nextDueOn()->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired</span> @break
    @default <span class="pill pill-pass">OK until {{ $appliance->nextDueOn()->format('j M Y') }}</span>
@endswitch
