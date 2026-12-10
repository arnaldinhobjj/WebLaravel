@switch($item->status())
    @case('damaged') <span class="pill pill-fail">{{ \App\Models\AsbestosItem::CONDITIONS[$item->currentCondition()] }} · act now</span> @break
    @case('overdue') <span class="due-badge is-overdue">Inspection overdue since {{ $item->nextDueOn()->format('j M Y') }}</span> @break
    @case('due') <span class="due-badge">Inspect by {{ $item->nextDueOn()->format('j M Y') }}</span> @break
    @case('removed') <span class="pill status-closed">Removed {{ $item->removed_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">{{ \App\Models\AsbestosItem::CONDITIONS[$item->currentCondition()] }} · next {{ $item->nextDueOn()->format('j M Y') }}</span>
@endswitch
