@extends('layouts.app')

@section('title', 'Lock-up checks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Lock-up checks</h2>
            <p class="page-sub">Whoever locks a building up at night goes through its checklist and says whether the alarm is set. Anything not secure is sent straight to security.</p>
        </div>
        @can('lockups.edit')
            <div class="page-head-actions">
                <a href="{{ route('lock-up.checklist') }}" class="btn">Checklist</a>
            </div>
        @endcan
    </div>

    @if (! $hasChecklist)
        <p class="notice">There’s no checklist yet. @can('lockups.edit') <a href="{{ route('lock-up.checklist') }}">Add the points to check</a>. @endcan</p>
    @endif

    @if ($buildings->isEmpty())
        <div class="empty-state"><p><strong>Add a building first.</strong></p></div>
    @else
        <div class="card table-scroll" id="buildings">
            <table class="access-table">
                <thead><tr><th>Building</th><th>Last locked up</th><th>Found</th><th></th></tr></thead>
                <tbody>
                    @foreach ($buildings as $building)
                        @php $last = $latest->get($building->id); @endphp
                        <tr>
                            <td>{{ $building->name }} @if ($building->code) <span class="muted">{{ $building->code }}</span> @endif</td>
                            <td class="nowrap">
                                @if ($last)
                                    <a href="{{ route('lock-up.show', $last) }}">{{ $last->checked_at->isToday() ? 'Today '.$last->checked_at->format('H:i') : $last->checked_at->format('D j M, H:i') }}</a>
                                    <div class="muted small">{{ $last->checkedBy?->name ?? 'Someone who has left' }}</div>
                                @else
                                    <span class="muted">Never</span>
                                @endif
                            </td>
                            <td>
                                @if ($last)
                                    <span @class(['pill', 'pill-pass' => $last->problems === 0, 'pill-fail' => $last->problems > 0])>{{ $last->problems === 0 ? 'All secure' : $last->problems.' '.Str::plural('problem', $last->problems) }}</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @can('lockups.create')
                                    <a href="{{ route('lock-up.create', $building) }}" class="btn btn-sm">Lock up</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="sub-title">Recent lock-ups</h3>
    @if ($recent->isEmpty())
        <div class="empty-state"><p><strong>No lock-ups recorded yet.</strong></p></div>
    @else
        <div class="card table-scroll" id="recent">
            <table class="access-table">
                <thead><tr><th>When</th><th>Building</th><th>By</th><th>Alarm</th><th>Found</th></tr></thead>
                <tbody>
                    @foreach ($recent as $check)
                        <tr>
                            <td class="nowrap"><a href="{{ route('lock-up.show', $check) }}">{{ $check->checked_at->format('D j M, H:i') }}</a></td>
                            <td>{{ $check->building?->name }}</td>
                            <td>{{ $check->checkedBy?->name ?? '—' }}</td>
                            <td>{{ $check->alarm_set ? 'Set' : 'Not set' }}</td>
                            <td><span @class(['pill', 'pill-pass' => $check->problems === 0, 'pill-fail' => $check->problems > 0])>{{ $check->problems === 0 ? 'All secure' : $check->problems.' '.Str::plural('problem', $check->problems) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
