@switch($fridge->status())
    @case('out') <span class="pill pill-fail">Out of range</span> @break
    @case('missing') <span class="due-badge is-overdue">No reading today</span> @break
    @default <span class="pill pill-pass">OK</span>
@endswitch
