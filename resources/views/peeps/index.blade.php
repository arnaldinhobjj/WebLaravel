@extends('layouts.app')

@section('title', 'Evacuation plans')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Evacuation plans</h2>
            <p class="page-sub">A personal emergency evacuation plan (PEEP) says how someone who needs help in an emergency is told about it, how they get out, and which buddies help them. Plans hold health details, so only the person, their buddies and fire wardens can see one.</p>
        </div>
    </div>

    @if ($counts)
        <div class="fire-status">
            <div @class(['card', 'stat-card', 'is-bad' => ($counts['overdue'] ?? 0) + ($counts['ended'] ?? 0) > 0])><span class="muted">Overdue or ended</span><strong>{{ ($counts['overdue'] ?? 0) + ($counts['ended'] ?? 0) }}</strong></div>
            <div class="card stat-card"><span class="muted">Review due in 30 days</span><strong>{{ $counts['due'] ?? 0 }}</strong></div>
            <div class="card stat-card"><span class="muted">Not agreed yet</span><strong>{{ $unagreed }}</strong></div>
        </div>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($plans->isEmpty())
                <div class="empty-state"><p><strong>{{ $seesAll ? 'No evacuation plans yet.' : 'You don’t have a plan, and you aren’t a buddy for anyone.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Person</th><th>Needs help with</th><th>Where</th><th>Buddies</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($plans as $plan)
                                <tr>
                                    <td><a href="{{ route('peeps.show', $plan) }}">{{ $plan->user->name }}</a></td>
                                    <td>{{ $plan->needLabels() }}</td>
                                    <td>{{ $plan->place() }}</td>
                                    <td>{{ $plan->buddies->pluck('name')->implode(', ') }}</td>
                                    <td>@include('peeps._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('peeps.edit')
            <aside class="ticket-sidebar">
                <form method="GET" action="{{ route('peeps.create') }}" class="card">
                    <h3 class="sub-title">Write a plan</h3>
                    <label class="field">
                        <span>For</span>
                        <select name="user_id" required>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}">{{ $person->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary">Start</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
