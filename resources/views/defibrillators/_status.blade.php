@switch($defibrillator->status())
    @case('failed') <span class="pill pill-fail">Not ready · failed check {{ $defibrillator->lastCheck->checked_on->format('j M') }}</span> @break
    @case('expired') <span class="pill pill-fail">{{ $defibrillator->firstExpiry()[0] }} expired {{ $defibrillator->firstExpiry()[1]->format('j M Y') }}</span> @break
    @case('never') <span class="due-badge is-overdue">Not checked yet</span> @break
    @case('overdue') <span class="due-badge is-overdue">Check overdue since {{ $defibrillator->nextCheckOn()->format('j M') }}</span> @break
    @case('expiring') <span class="due-badge">{{ $defibrillator->firstExpiry()[0] }} expire{{ $defibrillator->firstExpiry()[0] === 'Pads' ? '' : 's' }} {{ $defibrillator->firstExpiry()[1]->format('j M Y') }}</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $defibrillator->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">Ready · checked {{ $defibrillator->lastCheck->checked_on->format('j M') }}</span>
@endswitch
