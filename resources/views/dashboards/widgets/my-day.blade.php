{{-- The viewer's own day: each part shows only when it applies to them. --}}
@php
    $nothing = ($data['shifts'] ?? collect())->isEmpty() && ($data['bookings'] ?? collect())->isEmpty() && $data['actions']->isEmpty()
        && $data['keys']->isEmpty() && ($data['parcels'] ?? collect())->isEmpty() && ($data['policies'] ?? collect())->isEmpty() && ($data['more'] ?? []) === [];
@endphp
<p class="my-day-date muted">{{ today()->format('l j F') }}</p>
@if ($nothing)
    <p class="muted">Nothing on your list today.</p>
@else
    <ul class="dashboard-list my-day">
        @foreach ($data['shifts'] ?? [] as $shift)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="clock" :size="14" /> <a href="{{ route('shifts.index') }}">Shift {{ $shift->starts_at->format('H:i') }}–{{ $shift->ends_at->format('H:i') }}</a>@if ($shift->position) <span class="muted">· {{ $shift->position }}</span>@endif</span>
            </li>
        @endforeach
        @foreach ($data['bookings'] ?? [] as $booking)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="calendar" :size="14" /> <a href="{{ route('rooms.index') }}">{{ $booking->starts_at->format('H:i') }} {{ $booking->title }}</a> <span class="muted">· {{ $booking->room?->name }}</span></span>
            </li>
        @endforeach
        @foreach ($data['actions'] as $action)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="wrench" :size="14" /> <a href="{{ $action->sourceUrl() ?? route('corrective-actions.index') }}">{{ $action->title }}</a></span>
                <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->isOverdue() ? 'Overdue' : ($action->due_on->isToday() ? 'Today' : $action->due_on->format('D j M')) }}</span>
            </li>
        @endforeach
        @foreach ($data['keys'] as $issue)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="key" :size="14" /> You hold @can('keys.view')<a href="{{ route('keys.show', $issue->site_key_id) }}">{{ $issue->siteKey?->code }}</a>@else<strong>{{ $issue->siteKey?->code }}</strong>@endcan <span class="muted">· {{ $issue->siteKey?->opens }}</span></span>
                @if ($issue->due_back_on)
                    <span @class(['due-badge', 'is-overdue' => $issue->due_back_on->lt(today())])>Back {{ $issue->due_back_on->isToday() ? 'today' : $issue->due_back_on->format('j M') }}</span>
                @endif
            </li>
        @endforeach
        @foreach ($data['parcels'] ?? [] as $parcel)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="package" :size="14" /> <a href="{{ route('mailroom.mine') }}">{{ $parcel->label() }}</a> <span class="muted">· waiting at reception</span></span>
            </li>
        @endforeach
        @foreach ($data['policies'] ?? [] as $policy)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon name="shield" :size="14" /> Read and confirm <a href="{{ route('policies.show', $policy) }}">{{ $policy->title }}</a></span>
            </li>
        @endforeach
        @foreach ($data['more'] ?? [] as $item)
            <li class="dashboard-list-item">
                <span class="dashboard-list-text"><x-icon :name="$item['icon']" :size="14" /> <a href="{{ $item['url'] }}">{{ $item['text'] }}</a>@if ($item['note']) <span class="muted">· {{ $item['note'] }}</span>@endif</span>
                @if ($item['badge'])
                    <span @class(['due-badge', 'is-overdue' => $item['overdue']])>{{ $item['badge'] }}</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif
