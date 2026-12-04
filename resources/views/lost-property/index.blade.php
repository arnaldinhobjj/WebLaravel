@extends('layouts.app')

@section('title', 'Lost property')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Lost property <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">What was found on site and where it is kept. Things are held for {{ \App\Models\LostItem::HOLD_DAYS }} days.</p>
        </div>
        <div class="page-head-actions">
            @can('lost_property.create')
                <a href="{{ route('lost-property.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Log a found item</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Lost property">
        @foreach (\App\Models\LostItem::TABS as $key => $label)
            <a href="{{ route('lost-property.index', array_filter(['tab' => $key === 'held' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('lost-property.index') }}" class="filters">
        @if ($tab !== 'held') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search lost property</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="What, where, or LP number" autocomplete="off">
        </label>
    </form>

    @if ($items->isEmpty())
        <div class="empty-state">
            <x-icon name="package" :size="28" />
            <p><strong>Nothing here.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Number</th><th>Item</th><th>Found</th><th>Where</th><th>Kept in</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($items as $item)
                        <tr>
                            <td class="nowrap"><a href="{{ route('lost-property.show', $item) }}"><strong>{{ $item->reference() }}</strong></a></td>
                            <td>{{ $item->description }} <span class="muted small">{{ $item->categoryLabel() }}</span></td>
                            <td class="nowrap">{{ $item->found_at->format('j M Y') }}</td>
                            <td>{{ $item->place() }}</td>
                            <td>{{ $item->kept_in ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($item->isPastHold())
                                    <span class="pill pill-fail">Past hold</span>
                                @else
                                    <span @class(['pill', 'status-waiting' => $item->status === 'held', 'status-resolved' => $item->status === 'returned', 'status-closed' => $item->status === 'disposed'])>{{ $item->statusLabel() }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    @endif
@endsection
