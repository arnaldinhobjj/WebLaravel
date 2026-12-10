{{-- Safety checks on a timer: for each register the viewer may see, how many are late and how many are due soon. --}}
<ul class="checks-due">
    @foreach ($data['rows'] as $row)
        <li>
            <a href="{{ $row['url'] }}" class="checks-due-label">{{ $row['label'] }}</a>
            <span @class(['checks-due-count', 'is-bad' => $row['late'] > 0])><strong>{{ $row['late'] }}</strong> {{ $row['lateLabel'] }}</span>
            <span @class(['checks-due-count', 'is-warn' => $row['soon'] > 0])><strong>{{ $row['soon'] }}</strong> {{ $row['soonLabel'] }}</span>
        </li>
    @endforeach
</ul>
@if (collect($data['rows'])->sum('late') === 0 && collect($data['rows'])->sum('soon') === 0)
    <p class="muted">Everything is in date.</p>
@endif
