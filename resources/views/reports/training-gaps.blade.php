@extends('layouts.app')

@section('title', 'Training gaps')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Training gaps <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Everyone who hasn’t done, or whose certificate has run out or runs out within {{ \App\Models\TrainingRecord::EXPIRING_WITHIN_DAYS }} days, for a course one of their teams requires. Set what each team requires on its team page.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('reports.training-gaps.export', array_filter(['team' => $team, 'state' => $state])) }}" class="btn"><x-icon name="download" :size="16" /> CSV</a>
        </div>
    </div>

    <nav class="tabs" aria-label="Kind of gap">
        <a href="{{ route('reports.training-gaps', array_filter(['team' => $team])) }}" @class(['tab', 'is-active' => $state === null]) @if ($state === null) aria-current="page" @endif>All <span class="tab-count">{{ $counts->sum() }}</span></a>
        @foreach (\App\Http\Controllers\TrainingGapsController::STATES as $key => $label)
            <a href="{{ route('reports.training-gaps', array_filter(['team' => $team, 'state' => $key])) }}" @class(['tab', 'is-active' => $state === $key]) @if ($state === $key) aria-current="page" @endif>{{ $label }} <span class="tab-count">{{ $counts[$key] }}</span></a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('reports.training-gaps') }}" class="filters" data-auto-submit>
        @if ($state) <input type="hidden" name="state" value="{{ $state }}"> @endif
        <label class="field-inline">
            <span class="sr-only">Team</span>
            <select name="team">
                <option value="">Every team</option>
                @foreach ($teams as $option)
                    <option value="{{ $option->id }}" @selected($team === $option->id)>{{ $option->name }}</option>
                @endforeach
            </select>
        </label>
    </form>

    @if ($gaps->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>No gaps. Everyone has the training their teams require.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Person</th><th>Course</th><th>Gap</th><th>Teams</th></tr></thead>
                <tbody>
                    @foreach ($gaps as $gap)
                        <tr>
                            <td class="nowrap">@can('directory.view')<a href="{{ route('directory.show', $gap['person']) }}">{{ $gap['person']->name }}</a>@else{{ $gap['person']->name }}@endcan</td>
                            <td>{{ $gap['course']->name }}</td>
                            <td class="nowrap">
                                @if ($gap['record'] === null)
                                    <span class="pill pill-fail training-pill">Never done</span>
                                @else
                                    @include('training._cell', ['record' => $gap['record']])
                                @endif
                            </td>
                            <td>{{ $gap['teams']->implode(', ') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
