@extends('layouts.app')

@section('title', 'Data breaches')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Data breaches</h2>
            <p class="page-sub">Personal data lost, sent to the wrong person, seen by someone who shouldn’t have, or changed or destroyed by mistake. Report it here straight away, even if you’re not sure: one that risks people’s rights has to be reported to the regulator within {{ \App\Models\DataBreach::REPORT_WITHIN_HOURS }} hours of being discovered.</p>
        </div>
    </div>

    @if ($manages)
        <div class="fire-status">
            <div class="card stat-card"><span class="muted">Open</span><strong>{{ $openCount }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => $toReport > 0])><span class="muted">To assess or report</span><strong>{{ $toReport }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => $lateCount > 0])><span class="muted">Past 72 hours</span><strong>{{ $lateCount }}</strong></div>
        </div>
    @endif

    @php($reports = auth()->user()->can('breaches.create'))
    <div @class(['ticket-layout' => $reports])>
        <div>
            @if (count($tabs) > 1)
                <nav class="tabs" aria-label="Data breaches">
                    @foreach ($tabs as $key => $label)
                        <a href="{{ route('data-breaches.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif

            @if ($breaches->isEmpty())
                <div class="empty-state"><p><strong>No breaches here.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Breach</th><th>Discovered</th><th>Risk</th><th>Regulator</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($breaches as $breach)
                                <tr>
                                    <td class="wide-cell"><a href="{{ route('data-breaches.show', $breach) }}">{{ $breach->reference() }}: {{ $breach->title }}</a><div class="muted small">Reported by {{ $breach->reportedBy?->name ?? '—' }}</div></td>
                                    <td class="nowrap">{{ $breach->discovered_at->format('j M Y, H:i') }}</td>
                                    <td>{{ $breach->riskLabel() }}</td>
                                    <td class="nowrap">
                                        @if ($breach->reported_at)
                                            Reported {{ $breach->reported_at->format('j M') }}
                                        @elseif ($breach->isOpen() && $breach->mayNeedReporting())
                                            <span @class(['due-badge', 'is-overdue' => $breach->isReportOverdue()])>by {{ $breach->reportBy()->format('j M, H:i') }}</span>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                    <td><span @class(['pill', 'status-waiting' => $breach->isOpen(), 'status-closed' => ! $breach->isOpen()])>{{ $breach->isOpen() ? 'Open' : 'Closed' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $breaches->links() }}
            @endif
        </div>

        @if ($reports)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('data-breaches.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Report a breach</h3>
                    <label class="field">
                        <span>In a few words</span>
                        <input type="text" name="title" required maxlength="150" value="{{ old('title') }}" @error('title') aria-invalid="true" @enderror>
                        @error('title') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>When you found out</span>
                        <input type="datetime-local" name="discovered_at" required value="{{ old('discovered_at', now()->format('Y-m-d\TH:i')) }}" @error('discovered_at') aria-invalid="true" @enderror>
                        @error('discovered_at') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What happened</span>
                        <textarea name="description" rows="3" required maxlength="2000" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What data <small class="muted">(if you know)</small></span>
                        <input type="text" name="data_affected" maxlength="1000" placeholder="e.g. names and bank details" value="{{ old('data_affected') }}" @error('data_affected') aria-invalid="true" @enderror>
                        @error('data_affected') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How many people <small class="muted">(roughly, if you know)</small></span>
                        <input type="number" name="people_affected" min="0" value="{{ old('people_affected') }}" @error('people_affected') aria-invalid="true" @enderror>
                        @error('people_affected') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Report it</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
