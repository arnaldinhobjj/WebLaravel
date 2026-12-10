{{-- Work anniversaries in the next few weeks, soonest first. --}}
@if ($data['people'] === [])
    <p class="muted">No work anniversaries in the next {{ \App\Enums\DashboardWidgetType::ANNIVERSARY_DAYS }} days.</p>
@else
    <ul class="plain-list">
        @foreach ($data['people'] as $row)
            <li>
                <a href="{{ route('directory.show', $row['user']) }}">{{ $row['user']->name }}</a>
                · {{ $row['years'] }} {{ str('year')->plural($row['years']) }}
                <span class="muted">· {{ $row['on']->isToday() ? 'today' : $row['on']->format('D j M') }}</span>
            </li>
        @endforeach
    </ul>
@endif
