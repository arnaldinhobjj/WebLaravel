{{-- One small column chart per measure the viewer may see, the same months on each. --}}
<div class="trend-multiples">
    @foreach ($data['series'] as $series)
        <figure class="trend-multiple">
            <figcaption><a href="{{ $series['url'] }}">{{ $series['label'] }}</a> <span class="muted small">{{ number_format($series['total']) }} in {{ count($series['months']) }} months</span></figcaption>
            <ol class="dashboard-columns trend-columns" aria-label="{{ $series['label'] }} per month">
                @foreach ($series['months'] as $month)
                    <li class="dashboard-column" title="{{ $month['month']->format('F Y') }}: {{ $month['value'] }}">
                        <span class="dashboard-column-value">{{ $month['value'] ?: '' }}</span>
                        <span class="dashboard-column-track"><span class="dashboard-column-fill" style="height: {{ $series['max'] > 0 ? round($month['value'] / $series['max'] * 100, 1) : 0 }}%"></span></span>
                        <span class="dashboard-column-label" aria-hidden="true">{{ $month['month']->format('M') }}</span>
                        <span class="sr-only">{{ $month['month']->format('F Y') }}: {{ $month['value'] }}</span>
                    </li>
                @endforeach
            </ol>
        </figure>
    @endforeach
</div>
