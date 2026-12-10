@extends('layouts.app')

@section('title', 'Lock-up of '.$check->building?->name)

@section('content')
    <a href="{{ route('lock-up.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lock-up checks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Lock-up of {{ $check->building?->name }}</h2>
            <p class="page-sub">{{ $check->checked_at->format('l j F Y, H:i') }} by {{ $check->checkedBy?->name ?? 'someone who has left' }}</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($check->items->isEmpty())
                <div class="empty-state"><p><strong>There was nothing on the checklist.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Point</th><th>Found</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach ($check->items as $item)
                                <tr>
                                    <td>{{ $item->point }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $item->is_secure, 'pill-fail' => ! $item->is_secure])>{{ $item->is_secure ? 'Secure' : 'Not secure' }}</span></td>
                                    <td class="wide-cell">{{ $item->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($check->notes)
                <div class="card policy-body"><p>{{ $check->notes }}</p></div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="facts">
                    <div><dt>Alarm</dt><dd>{{ $check->alarm_set ? 'Set' : 'Not set' }}</dd></div>
                    <div><dt>Problems</dt><dd>{{ $check->problems }}</dd></div>
                </dl>
                @can('incidents.create')
                    @if ($check->problems > 0)
                        <a href="{{ route('incidents.create', ['title' => 'Lock-up problem at '.$check->building?->name]) }}" class="btn btn-sm">Report as an incident</a>
                    @endif
                @endcan
            </div>
        </aside>
    </div>
@endsection
