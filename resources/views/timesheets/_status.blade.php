@php($label = \App\Models\Timesheet::STATUSES[$timesheet->status] ?? $timesheet->status)
@switch($timesheet->status)
    @case('approved') <span class="pill pill-pass">{{ $label }}</span> @break
    @case('rejected') <span class="pill pill-fail">{{ $label }}</span> @break
    @case('submitted') <span class="due-badge">{{ $label }}</span> @break
    @default <span class="muted">{{ $label }}</span>
@endswitch
