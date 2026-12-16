@extends('layouts.app')

@section('title', 'Inspections')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Inspections <x-icon name="check" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Walk round with a checklist, mark each item pass, fail or not applicable, and raise an action for anything that failed.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('inspections.schedule') }}" class="btn"><x-icon name="calendar" :size="16" /> Schedule</a>
            @can('inspections.edit')
                <a href="{{ route('inspections.templates') }}" class="btn">Checklists</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <nav class="tabs" aria-label="Inspections">
                @foreach (\App\Models\Inspection::TABS as $key => $label)
                    <a href="{{ route('inspections.index', ['tab' => $key === 'open' ? null : $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                        {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            @if ($inspections->isEmpty())
                <div class="empty-state">
                    <x-icon name="check" :size="28" />
                    <p><strong>No inspections here.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>#</th><th>Checklist</th><th>Where</th><th>By</th><th>{{ $tab === 'open' ? 'Started' : 'Finished' }}</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach ($inspections as $inspection)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('inspections.show', $inspection) }}">#{{ $inspection->id }}</a></td>
                                    <td><a href="{{ route('inspections.show', $inspection) }}"><strong>{{ $inspection->title }}</strong></a></td>
                                    <td>{{ $inspection->whereLabel() ?: '—' }}</td>
                                    <td>{{ $inspection->inspector?->name ?? '—' }}</td>
                                    <td class="nowrap">{{ ($inspection->completed_at ?? $inspection->created_at)->format('j M Y') }}</td>
                                    <td class="nowrap">
                                        @if (! $inspection->isDone())
                                            <span class="pill status-in_progress">{{ $inspection->answered_count }} of {{ $inspection->items_count }}</span>
                                        @elseif ($inspection->failed_count > 0)
                                            <span class="pill pill-fail">{{ $inspection->failed_count }} failed</span>
                                        @else
                                            <span class="pill status-resolved">All passed</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $inspections->links() }}
            @endif
        </div>

        @can('inspections.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('inspections.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Start an inspection</h3>
                    @if ($templates->isEmpty())
                        <p class="muted">There are no checklists yet.</p>
                    @else
                        <label class="field">
                            <span>Checklist</span>
                            <select name="inspection_template_id" required>
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}" @selected((string) old('inspection_template_id') === (string) $template->id)>{{ $template->name }} ({{ count($template->items) }})</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Building <small>(optional)</small></span>
                            <select name="building_id">
                                <option value="">—</option>
                                @foreach ($buildings as $building)
                                    <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Where exactly <small>(optional)</small></span>
                            <input type="text" name="location" maxlength="160" value="{{ old('location') }}" placeholder="e.g. Ground floor kitchen">
                        </label>
                        <button type="submit" class="btn btn-primary">Start</button>
                    @endif
                </form>
            </aside>
        @endcan
    </div>
@endsection
