@extends('layouts.app')

@section('title', 'Corrective actions')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Corrective actions <x-icon name="check" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Follow-up work from incidents, risks and inspections: who does it, by when, and how it was done.</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Corrective actions">
        @foreach (\App\Models\CorrectiveAction::TABS as $key => $label)
            <a href="{{ route('corrective-actions.index', $key === 'mine' ? [] : ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    @if ($actions->isEmpty())
        <div class="empty-state">
            <x-icon name="check" :size="28" />
            <p><strong>{{ $tab === 'mine' ? 'Nothing for you to do.' : 'No actions here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Action</th><th>From</th><th>Owner</th><th>{{ $tab === 'done' ? 'Done' : 'Due' }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($actions as $action)
                        <tr>
                            <td>
                                <strong>{{ $action->title }}</strong>
                                @if ($action->done_note) <br><span class="muted">{{ $action->done_note }} — {{ $action->doneBy?->name ?? 'someone' }}</span> @endif
                            </td>
                            <td>
                                @if ($action->incident_id === null || $action->incident?->isVisibleTo($me))
                                    <a href="{{ $action->sourceUrl() }}">{{ $action->sourceLabel() }}</a>
                                @else
                                    {{ $action->sourceLabel() }}
                                @endif
                            </td>
                            <td>{{ $action->owner?->name ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($action->done_at)
                                    {{ $action->done_at->format('j M Y') }}
                                @else
                                    <span @class(['due-badge', 'is-overdue' => $action->isOverdue()])>{{ $action->isOverdue() ? 'Overdue' : 'Due' }} {{ $action->due_on->format('j M Y') }}</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if ($action->canBeCompletedBy($me))
                                    @include('corrective-actions._done-form')
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $actions->links() }}
    @endif
@endsection
