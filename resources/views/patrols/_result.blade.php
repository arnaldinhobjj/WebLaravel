{{-- What a finished patrol found: missed checkpoints and problems. --}}
@if ($patrol->missed_count === 0 && $patrol->problem_count === 0)
    <span class="pill pill-pass">All clear</span>
@else
    @if ($patrol->missed_count > 0) <span class="pill pill-fail">{{ $patrol->missed_count }} missed</span> @endif
    @if ($patrol->problem_count > 0) <span class="pill severity-high">{{ $patrol->problem_count }} {{ str('problem')->plural($patrol->problem_count) }}</span> @endif
@endif
