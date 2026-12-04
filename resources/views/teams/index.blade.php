@extends('layouts.app')

@section('title', 'Teams')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Teams <x-icon name="users" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Teams across departments, who is on shift and who is missing the training the team needs.</p>
        </div>
        <div class="page-head-actions">
            @can('teams.create')
                <a href="{{ route('teams.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New team</a>
            @endcan
        </div>
    </div>

    @if ($teams->isEmpty())
        <div class="empty-state">
            <x-icon name="users" :size="28" />
            <p><strong>No teams yet.</strong></p>
        </div>
    @else
        <ul class="directory-grid">
            @foreach ($teams as $team)
                <li class="card building-card">
                    <a href="{{ route('teams.show', $team) }}" class="directory-name">{{ $team->name }}</a>
                    <span class="muted small">{{ $team->description ?? '' }}</span>
                    <span class="small">Lead: {{ $team->lead?->name ?? 'nobody' }}</span>
                    <span class="building-counts">
                        <span class="pill">{{ $team->members->count() }} {{ str('member')->plural($team->members->count()) }}</span>
                        @can('shifts.view')
                            @if ($onShift[$team->id] > 0)
                                <span class="pill status-resolved"><span class="pill-dot"></span> {{ $onShift[$team->id] }} on shift now</span>
                            @endif
                        @endcan
                        @can('training.view')
                            @if ($gaps[$team->id] > 0)
                                <span class="pill pill-fail">{{ $gaps[$team->id] }} training {{ str('gap')->plural($gaps[$team->id]) }}</span>
                            @elseif ($team->requiredCourses->isNotEmpty())
                                <span class="pill pill-pass">Training complete</span>
                            @endif
                        @endcan
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
