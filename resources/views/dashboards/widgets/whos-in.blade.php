{{-- Today's in/out board: a count for each status, then who is in the office. --}}
@php
    $statuses = ['office' => 'In the office', 'site' => 'On another site', 'home' => 'Working from home', 'leave' => 'On leave', 'out' => 'Out', 'unknown' => 'Not set'];
    $shown = 12;
@endphp
<p class="my-day-date muted">{{ today()->format('l j F') }} · {{ $data['total'] }} {{ str('person')->plural($data['total']) }}</p>
<ul class="whos-in-counts">
    @foreach ($statuses as $status => $label)
        @if (($data['counts'][$status] ?? 0) > 0)
            <li><span class="whereabouts-dot whereabouts-{{ $status }}"></span> <strong>{{ $data['counts'][$status] }}</strong> <span class="muted">{{ $label }}</span></li>
        @endif
    @endforeach
</ul>
@if ($data['inOffice']->isEmpty())
    <p class="muted">Nobody has said they’re in the office today.</p>
@else
    <p class="whos-in-names">
        <span class="muted">In:</span>
        {{ $data['inOffice']->take($shown)->pluck('name')->implode(', ') }}@if ($data['inOffice']->count() > $shown) <span class="muted">and {{ $data['inOffice']->count() - $shown }} more</span>@endif
    </p>
@endif
<p class="whos-in-link"><a href="{{ route('whereabouts.index') }}">Open the in/out board</a></p>
