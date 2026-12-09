@extends('layouts.app')

@section('title', 'Pulse')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Pulse</h2>
            <p class="page-sub">One question a week: how was your week? Answers are anonymous: no name or time is kept with them.</p>
        </div>
    </div>

    <div class="pulse-layout">
        <div class="card">
            <h3 class="sub-title">Week of {{ $week->format('j M') }}</h3>
            @if ($answered)
                <p><strong>You’ve answered this week. Thanks!</strong></p>
                <p class="muted">The next question opens on {{ $week->addWeek()->format('l j M') }}.</p>
            @else
                <form method="POST" action="{{ route('pulse.store') }}">
                    @csrf
                    <fieldset class="pulse-scores">
                        <legend>How was your week?</legend>
                        @foreach (\App\Models\PulseAnswer::SCORES as $score => $label)
                            <label class="pulse-score">
                                <input type="radio" name="score" value="{{ $score }}" required @checked((int) old('score') === $score)>
                                <span><strong>{{ $score }}</strong>{{ $label }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                    @error('score') <p class="field-error">{{ $message }}</p> @enderror
                    <label class="field">
                        <span>Anything to add? <small class="muted">(optional)</small></span>
                        <textarea name="comment" rows="3" maxlength="500" @error('comment') aria-invalid="true" @enderror>{{ old('comment') }}</textarea>
                        @error('comment') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <p class="muted small">Don’t name yourself or others if you want to stay anonymous.</p>
                    <button type="submit" class="btn btn-primary">Send</button>
                </form>
            @endif
        </div>

        @can('pulse.results')
            <div>
                <h3 class="sub-title">Results</h3>
                <p class="muted small">A week’s results show once it has ended, if {{ \App\Models\PulseAnswer::MIN_TO_SHOW }} or more people answered.</p>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Week of</th><th class="num">Answers</th><th class="num">Average</th><th>Spread (1 → 5)</th></tr></thead>
                        <tbody>
                            @foreach ($weeks as $row)
                                <tr @class(['is-selected' => $chosen && $chosen['start'] === $row['start']])>
                                    <td class="nowrap">
                                        @if ($row['shown'])
                                            <a href="{{ route('pulse.index', ['week' => $row['start']]) }}">{{ $row['label'] }}</a>
                                        @else
                                            {{ $row['label'] }}
                                        @endif
                                    </td>
                                    <td class="num">{{ $row['count'] }}</td>
                                    <td class="num">{{ $row['shown'] ? number_format($row['average'], 1) : '—' }}</td>
                                    <td>
                                        @if ($row['shown'])
                                            <span class="pulse-spread" aria-label="{{ collect($row['spread'])->map(fn ($count, $score) => "{$count} × {$score}")->implode(', ') }}">
                                                @foreach ($row['spread'] as $score => $count)
                                                    <span class="pulse-spread-{{ $score }}" style="flex-grow: {{ $count }}" title="{{ $count }} × {{ $score }}"></span>
                                                @endforeach
                                            </span>
                                        @elseif ($row['open'])
                                            <span class="muted small">Shows when the week ends</span>
                                        @elseif ($row['count'] > 0)
                                            <span class="muted small">Too few answers</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($chosen)
                    <h3 class="sub-title">Comments, week of {{ $chosen['label'] }}</h3>
                    @if ($comments->isEmpty())
                        <p class="muted">No comments that week.</p>
                    @else
                        <ul class="plain-list pulse-comments">
                            @foreach ($comments as $answer)
                                <li><span class="tab-count">{{ $answer->score }}</span> {{ $answer->comment }}</li>
                            @endforeach
                        </ul>
                    @endif
                @endif
            </div>
        @endcan
    </div>
@endsection
