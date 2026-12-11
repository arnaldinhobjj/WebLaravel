@php($check = $person->lastRightToWorkCheck)
@switch(\App\Http\Controllers\RightToWorkController::statusOf($person))
    @case('missing') <span class="due-badge is-overdue">No check on file</span> @break
    @case('expired') <span class="due-badge is-overdue">Permission ran out {{ $check->expires_on->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Follow-up by {{ $check->expires_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">{{ $check->expires_on ? 'Until '.$check->expires_on->format('j M Y') : 'No time limit' }}</span>
@endswitch
