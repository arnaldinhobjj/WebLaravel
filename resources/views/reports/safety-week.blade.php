@extends('layouts.app')

@section('title', 'Safety week')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Safety week</h2>
            <p class="page-sub">{{ $week->start->format('D j M') }} to {{ $week->end->format('D j M Y') }}{{ $week->end->gte(today()) ? ', so far' : '' }}. Incidents, first aid, fire alarm tests, roll calls, permits, toolbox talks and corrective actions, from the registers you can see.</p>
        </div>
        <div class="page-actions no-print">
            <a href="{{ route('reports.safety-week', ['week' => $previous]) }}" class="btn"><x-icon name="arrow-left" :size="16" /> Week before</a>
            @if ($next)
                <a href="{{ route('reports.safety-week', ['week' => $next]) }}" class="btn">Week after <x-icon name="chevron-right" :size="16" /></a>
            @endif
            <a href="{{ route('reports.scheduled') }}" class="btn"><x-icon name="inbox" :size="16" /> Email me this</a>
            <button type="button" class="btn" data-print><x-icon name="printer" :size="16" /> Print</button>
        </div>
    </div>

    @foreach ($sections as $section)
        <section class="safety-week-section">
            <h3 class="sub-title"><a href="{{ $section['url'] }}">{{ $section['label'] }}</a></h3>
            <ul class="report-figures">
                @foreach ($section['figures'] as $figure)
                    <li @class(['card', 'report-figure', 'needs-attention' => $figure['bad']])>
                        <span class="report-figure-label">{{ $figure['label'] }}</span>
                        <strong class="report-figure-value">{{ $figure['value'] }}</strong>
                    </li>
                @endforeach
            </ul>
            @if ($section['items'] !== [])
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($section['items'] as $item)
                            <li>
                                <span class="muted nowrap">{{ $item['when']->format('D j M') }}</span> ·
                                @if ($item['url']) <a href="{{ $item['url'] }}">{{ $item['text'] }}</a> @else {{ $item['text'] }} @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endforeach
@endsection
