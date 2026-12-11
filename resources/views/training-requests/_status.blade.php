@php($label = \App\Models\TrainingRequest::STATUSES[$trainingRequest->status] ?? $trainingRequest->status)
@switch($trainingRequest->status)
    @case('pending') <span class="due-badge">{{ $label }}</span> @break
    @case('approved') <span class="due-badge">{{ $label }}</span> @break
    @case('booked') <span class="pill pill-pass">Booked for {{ $trainingRequest->booked_on->format('j M Y') }}</span> @break
    @case('done') <span class="pill pill-pass">{{ $label }}</span> @break
    @case('declined') <span class="pill pill-fail">{{ $label }}</span> @break
    @default <span class="pill status-closed">{{ $label }}</span>
@endswitch
