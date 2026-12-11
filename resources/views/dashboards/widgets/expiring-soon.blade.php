{{-- What runs out in the next few weeks, or already has, soonest first, from the registers the viewer may see. --}}
@if ($data['items'] === [])
    <p class="muted">Nothing runs out in the next {{ \App\Enums\DashboardWidgetType::EXPIRING_DAYS }} days.</p>
@else
    <ul class="plain-list">
        @foreach ($data['items'] as $item)
            <li>
                <a href="{{ $item['url'] }}">{{ $item['name'] }}</a>
                <span class="muted">· {{ $item['detail'] }}</span>
                @include('reports._expiry-badge', ['date' => $item['date']])
            </li>
        @endforeach
    </ul>
    @if ($data['total'] > count($data['items']))
        <p class="small"><a href="{{ route('reports.expiring', ['days' => 30]) }}">All {{ $data['total'] }} on the Expiring soon report</a></p>
    @endif
@endif
