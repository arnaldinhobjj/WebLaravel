@php($check = $person->lastDrivingLicenceCheck)
@switch(\App\Http\Controllers\DrivingLicenceController::statusOf($person))
    @case('missing') <span class="due-badge is-overdue">No check on file</span> @break
    @case('invalid') <span class="pill pill-fail">Must not drive</span> @break
    @case('expired') <span class="pill pill-fail">Photocard ran out {{ $check->licence_expires_on->format('j M Y') }}</span> @break
    @case('overdue') <span class="due-badge is-overdue">Check overdue since {{ $check->nextCheckOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Check by {{ $check->nextCheckOn()->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">Next check {{ $check->nextCheckOn()->format('j M Y') }}</span>
@endswitch
