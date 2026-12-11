@extends('layouts.app')

@section('title', 'One-to-ones and appraisals')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">One-to-ones and appraisals</h2>
            <p class="page-sub">Regular one-to-ones and a yearly appraisal for everyone, written up by their manager. Appraisals are due a year after the last one, or a year after someone started.</p>
        </div>
        <a href="{{ route('appraisals.show', \App\Support\CurrentUser::get()) }}" class="btn">Your own</a>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $appraisalsOverdue > 0])><span class="muted">Appraisals overdue</span><strong>{{ $appraisalsOverdue }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $oneToOnesOverdue > 0])><span class="muted">One-to-ones overdue</span><strong>{{ $oneToOnesOverdue }}</strong></div>
    </div>

    @if ($seesAll)
        <nav class="tabs" aria-label="One-to-ones">
            @foreach (\App\Http\Controllers\AppraisalController::TABS as $key => $label)
                <a href="{{ route('appraisals.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    @endif

    @if ($people->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'team' ? 'Nobody reports to you.' : 'Nobody here.' }}</strong></p>@if ($tab === 'team')<p class="muted">People show here once their “Reports to” is set to you on their profile.</p>@endif</div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Person</th>@if ($tab === 'all')<th>Manager</th>@endif<th>Last one-to-one</th><th>Last appraisal</th><th>Next appraisal</th></tr></thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr>
                            <td><a href="{{ route('appraisals.show', $person) }}">{{ $person->name }}</a> @if ($person->job_title) <div class="muted small">{{ $person->job_title }}</div> @endif</td>
                            @if ($tab === 'all')<td>{{ $person->manager?->name ?? '—' }}</td>@endif
                            <td class="nowrap">@include('appraisals._one_to_one')</td>
                            <td class="nowrap">{{ $person->lastAppraisal?->held_on->format('j M Y') ?? '—' }}</td>
                            <td class="nowrap">@include('appraisals._status')</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
