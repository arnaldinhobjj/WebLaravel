@extends('layouts.app')

@section('title', $patrolRoute->name)

@section('content')
    <a href="{{ route('patrols.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Patrols</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $patrolRoute->name }}</h2>
            <p class="page-sub">
                {{ collect([$patrolRoute->description, $patrolRoute->building?->label(), $patrolRoute->every_hours ? 'every '.$patrolRoute->every_hours.' hours' : null])->filter()->implode(' · ') }}
                @if ($patrolRoute->isOverdue()) <span class="pill pill-fail">Overdue</span> @endif
            </p>
        </div>
        <div class="page-head-actions">
            @can('patrols.create')
                <form method="POST" action="{{ route('patrols.start', $patrolRoute) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary"><x-icon name="play" :size="16" /> Start patrol</button>
                </form>
            @endcan
            @can('patrols.edit')
                <a href="{{ route('patrols.routes.edit', $patrolRoute) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">History</h3>
            @if ($patrols->isEmpty())
                <p class="muted">Not walked yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Started</th><th>By</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach ($patrols as $patrol)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('patrols.show', $patrol) }}">{{ $patrol->started_at->format('D j M, H:i') }}</a></td>
                                    <td>{{ $patrol->user?->name ?? 'Someone' }}</td>
                                    <td>
                                        @if ($patrol->finished_at)
                                            @include('patrols._result')
                                        @else
                                            <span class="pill status-in_progress">Not finished</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Checkpoints</h3>
                <ol class="checkpoint-list">
                    @foreach ($patrolRoute->checkpoints as $checkpoint)
                        <li>{{ $checkpoint->name }}</li>
                    @endforeach
                </ol>
            </div>
            @can('patrols.delete')
                <form method="POST" action="{{ route('patrols.routes.destroy', $patrolRoute) }}" data-confirm="Remove the route {{ $patrolRoute->name }} and every patrol walked on it?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this route</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
