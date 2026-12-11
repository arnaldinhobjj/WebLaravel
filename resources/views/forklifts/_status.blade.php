@switch($forklift->status())
    @case('failed') <span class="pill pill-fail">Off road · failed its check</span> @break
    @case('unchecked') <span class="due-badge">Not checked today</span> @break
    @case('retired') <span class="pill status-closed">Retired {{ $forklift->retired_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">Checked today</span>
@endswitch
