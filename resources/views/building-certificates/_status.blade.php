@switch($certificate->status())
    @case('unsatisfactory') <span class="pill pill-fail">Unsatisfactory</span> @break
    @case('expired') <span class="due-badge is-overdue">Expired {{ $certificate->expires_on->format('j M Y') }}</span> @break
    @case('expiring') <span class="due-badge">Expires {{ $certificate->expires_on->format('j M Y') }}</span> @break
    @default <span class="pill pill-pass">In date · expires {{ $certificate->expires_on->format('j M Y') }}</span>
@endswitch
