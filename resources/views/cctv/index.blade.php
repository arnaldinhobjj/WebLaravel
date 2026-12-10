@extends('layouts.app')

@section('title', 'CCTV requests')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">CCTV requests</h2>
            <p class="page-sub">Ask to view or copy footage. The recorder keeps {{ \App\Models\CctvRequest::RECORDER_DAYS }} days, so ask quickly. Footage is personal data: @can('cctv.manage') you see every request. @else you only see your own requests. @endcan</p>
        </div>
        @can('cctv.create')
            <div class="page-head-actions">
                <a href="{{ route('cctv.create') }}" class="btn btn-primary">Ask for footage</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $waiting > 0])>
            <span class="muted">Waiting for a decision</span>
            <strong>{{ $waiting }}</strong>
        </div>
        @can('cctv.manage')
            <div @class(['card', 'stat-card', 'is-bad' => $keptTooLong > 0])>
                <span class="muted">Copies kept too long</span>
                <strong>{{ $keptTooLong }}</strong>
            </div>
        @endcan
    </div>

    <nav class="tabs" aria-label="CCTV requests">
        @foreach (\App\Models\CctvRequest::TABS as $key => $label)
            <a href="{{ route('cctv.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($requests->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'released' ? 'No copies of footage are held.' : 'No requests here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Asked</th><th>Footage</th><th>Why</th><th>By</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach ($requests as $cctv)
                        <tr>
                            <td class="nowrap"><a href="{{ route('cctv.show', $cctv) }}">{{ $cctv->created_at->format('j M Y') }}</a></td>
                            <td class="wide-cell">{{ $cctv->cameras }} <div class="muted small">{{ $cctv->footage_from->format('D j M H:i') }} – {{ $cctv->footage_to->format($cctv->footage_to->isSameDay($cctv->footage_from) ? 'H:i' : 'D j M H:i') }}</div></td>
                            <td>{{ $cctv->reasonLabel() }} @if ($cctv->requester_name) <div class="muted small">{{ $cctv->requester_name }}</div> @endif</td>
                            <td>{{ $cctv->requestedBy?->name ?? '—' }}</td>
                            <td class="nowrap">
                                <span @class(['pill', 'pill-pass' => $cctv->status === 'approved', 'pill-fail' => $cctv->status === 'refused', 'status-closed' => $cctv->status === 'closed'])>{{ $cctv->statusLabel() }}</span>
                                @if ($cctv->isKeptTooLong()) <span class="due-badge is-overdue">Delete the copy</span> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    @endif
@endsection
