@extends('layouts.app')

@section('title', $term === '' ? 'Search' : "Search: {$term}")

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Search</h2>
            <p class="page-sub">People, keys, parking permits, permits to work, the fleet and policies you can see.</p>
        </div>
    </div>

    @if (mb_strlen($term) < \App\Services\GlobalSearch::MIN_LENGTH)
        <p class="muted">Type at least {{ \App\Services\GlobalSearch::MIN_LENGTH }} characters in the search box.</p>
    @elseif ($groups === [])
        <div class="empty-state">
            <x-icon name="search" :size="28" />
            <p><strong>Nothing found for “{{ $term }}”.</strong></p>
        </div>
    @else
        @foreach ($groups as $group)
            <h3 class="sub-title">{{ $group['label'] }} <span class="tab-count">{{ count($group['items']) }}{{ $group['more'] ? '+' : '' }}</span></h3>
            <ul class="card plain-list padded-list find-list">
                @foreach ($group['items'] as $item)
                    <li><a href="{{ $item['url'] }}"><strong>{{ $item['title'] }}</strong></a> @if ($item['detail'] !== '')<span class="muted">· {{ $item['detail'] }}</span>@endif</li>
                @endforeach
            </ul>
            @if ($group['more'])
                <p class="small"><a href="{{ $group['more'] }}">See all in {{ $group['label'] }} <x-icon name="chevron-right" :size="12" /></a></p>
            @endif
        @endforeach
    @endif
@endsection
