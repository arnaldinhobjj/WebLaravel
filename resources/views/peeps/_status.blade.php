@switch($plan->status())
    @case('ended') <span class="due-badge is-overdue">Temporary need ended {{ $plan->temporary_until->format('j M Y') }}</span> @break
    @case('overdue') <span class="due-badge is-overdue">Review overdue since {{ $plan->reviewDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Review by {{ $plan->reviewDueOn()->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">{{ $plan->temporary_until ? 'Until '.$plan->temporary_until->format('j M Y') : 'Review by '.$plan->reviewDueOn()->format('j M Y') }}</span>
@endswitch
@if ($plan->agreed_at === null) <span class="due-badge">Not agreed yet</span> @endif
