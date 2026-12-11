@extends('layouts.app')

@section('title', 'Backups')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Backups</h2>
            <p class="page-sub">Each backup, checked regularly to make sure it ran (weekly for daily backups, fortnightly for weekly ones, monthly for monthly ones), and restored from now and then to prove it works. A failure tells whoever looks after backups.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $failing > 0])><span class="muted">Failing</span><strong>{{ $failing }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $checksDue > 0])><span class="muted">Checks due</span><strong>{{ $checksDue }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $restoresDue > 0])><span class="muted">Test restores due</span><strong>{{ $restoresDue }}</strong></div>
        <div class="card stat-card"><span class="muted">Kept off site</span><strong>{{ $offsite }} of {{ $total }}</strong></div>
    </div>

    @php($adds = auth()->user()->can('backups.create'))
    <div @class(['ticket-layout' => $adds])>
        <div>
            <nav class="tabs" aria-label="Backups">
                <a href="{{ route('backups.index') }}" @class(['tab', 'is-active' => $tab === 'active']) @if ($tab === 'active') aria-current="page" @endif>In use</a>
                <a href="{{ route('backups.index', ['tab' => 'retired']) }}" @class(['tab', 'is-active' => $tab === 'retired']) @if ($tab === 'retired') aria-current="page" @endif>Retired</a>
            </nav>

            @if ($jobs->isEmpty())
                <div class="empty-state"><p><strong>No backups here.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Backup</th><th>Runs</th><th>Last checked</th><th>Last test restore</th><th>Looked after by</th></tr></thead>
                        <tbody>
                            @foreach ($jobs as $job)
                                <tr>
                                    <td class="wide-cell">
                                        <a href="{{ route('backups.show', $job) }}">{{ $job->name }}</a>
                                        @if ($job->isFailing()) <span class="pill pill-fail">Failing</span> @endif
                                        <div class="muted small">{{ $job->destination }}@if ($job->offsite) · off site @endif</div>
                                    </td>
                                    <td>{{ $job->frequencyLabel() }}</td>
                                    <td class="nowrap">
                                        {{ $job->latestBackupCheck?->checked_on->format('j M Y') ?? 'Never' }}
                                        @if ($job->isCheckDue()) <div class="due-badge is-overdue">due</div> @endif
                                    </td>
                                    <td class="nowrap">
                                        {{ $job->latestRestoreTest?->checked_on->format('j M Y') ?? 'Never' }}
                                        @if ($job->isRestoreTestDue()) <div class="due-badge is-overdue">due</div>
                                        @elseif ($job->isActive()) <div class="muted small">next by {{ $job->restoreTestDueOn()->format('j M Y') }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $job->owner?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($adds)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('backups.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a backup</h3>
                    @include('backups._fields', ['job' => null])
                    <button type="submit" class="btn btn-primary">Add</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
