@switch($operator->status())
    @case('expired') <span class="due-badge is-overdue">Expired {{ $operator->expires_on->format('j M Y') }}</span> @break
    @case('expiring') <span class="due-badge">Refresher by {{ $operator->expires_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">Until {{ $operator->expires_on->format('j M Y') }}</span>
@endswitch
