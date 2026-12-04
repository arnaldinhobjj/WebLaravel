@extends('layouts.app')

@section('title', 'Patrols')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Patrols <x-icon name="route" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Patrol routes, who is out on one now, and what recent patrols found.</p>
        </div>
        <div class="page-head-actions">
            @can('patrols.edit')
                <a href="{{ route('patrols.routes.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New route</a>
            @endcan
        </div>
    </div>

    @if ($walking->isNotEmpty())
        <h3 class="sub-title">Out on patrol now</h3>
        <ul class="card patrol-list">
            @foreach ($walking as $patrol)
                <li>
                    <span class="pill status-in_progress"><span class="pill-dot"></span> Walking</span>
                    <a href="{{ route('patrols.show', $patrol) }}"><strong>{{ $patrol->route->name }}</strong></a>
                    <span class="muted">{{ $patrol->user?->name ?? 'Someone' }}, since {{ $patrol->started_at->format($patrol->started_at->isToday() ? 'H:i' : 'D j M H:i') }}</span>
                </li>
            @endforeach
        </ul>
    @endif

    <h3 class="sub-title">Routes</h3>
    @if ($routes->isEmpty())
        <p class="muted">No patrol routes yet.</p>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Route</th><th>Checkpoints</th><th>How often</th><th>Last patrol</th><th><span class="sr-only">Start</span></th></tr></thead>
                <tbody>
                    @foreach ($routes as $patrolRoute)
                        <tr>
                            <td>
                                <a href="{{ route('patrols.routes.show', $patrolRoute) }}"><strong>{{ $patrolRoute->name }}</strong></a>
                                @if ($patrolRoute->building) <br><span class="muted small">{{ $patrolRoute->building->label() }}</span> @endif
                            </td>
                            <td>{{ $patrolRoute->checkpoints_count }}</td>
                            <td>{{ $patrolRoute->every_hours ? 'Every '.$patrolRoute->every_hours.' h' : '—' }}</td>
                            <td>
                                @if ($last = $patrolRoute->lastPatrol)
                                    {{ $last->finished_at->diffForHumans() }} · {{ $last->user?->name ?? 'someone' }}
                                    @if ($last->missed_count > 0) <span class="pill pill-fail">{{ $last->missed_count }} missed</span> @endif
                                @else
                                    <span class="muted">Never</span>
                                @endif
                                @if ($patrolRoute->isOverdue()) <span class="pill pill-fail">Overdue</span> @endif
                            </td>
                            <td>
                                @can('patrols.create')
                                    @if ($patrolRoute->checkpoints_count > 0)
                                        <form method="POST" action="{{ route('patrols.start', $patrolRoute) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm"><x-icon name="play" :size="14" /> Start patrol</button>
                                        </form>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="sub-title">Recent patrols</h3>
    @if ($recent->isEmpty())
        <p class="muted">No patrols yet.</p>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Finished</th><th>Route</th><th>By</th><th>Took</th><th>Result</th></tr></thead>
                <tbody>
                    @foreach ($recent as $patrol)
                        <tr>
                            <td class="nowrap"><a href="{{ route('patrols.show', $patrol) }}">{{ $patrol->finished_at->format('D j M, H:i') }}</a></td>
                            <td>{{ $patrol->route->name }}</td>
                            <td>{{ $patrol->user?->name ?? 'Someone' }}</td>
                            <td class="nowrap">{{ (int) $patrol->started_at->diffInMinutes($patrol->finished_at) }} min</td>
                            <td>@include('patrols._result')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
