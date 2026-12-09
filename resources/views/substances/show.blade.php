@extends('layouts.app')

@section('title', $substance->name)

@section('content')
    <a href="{{ route('substances.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Hazardous substances</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $substance->name }}</h2>
            <p class="page-sub"><span class="pill-row">@include('substances._hazards')</span></p>
        </div>
        @can('substances.edit')
            <div class="page-head-actions">
                <a href="{{ route('substances.edit', $substance) }}" class="btn">Edit</a>
            </div>
        @endcan
    </div>

    @if ($substance->archived_at)
        <p class="notice">No longer kept on site since {{ $substance->archived_at->format('j M Y') }}.</p>
    @elseif ($substance->reviewState() === 'overdue')
        <p class="notice notice-warning">{{ $substance->reviewed_on ? 'The assessment was due for review on '.$substance->reviewDueOn()->format('j M Y').'.' : 'This assessment has never been reviewed.' }} Check the safety data sheet is current and the controls still work.</p>
    @endif

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="profile-facts substance-facts">
                    @if ($substance->supplier) <dt>Supplier</dt><dd>{{ $substance->supplier }}</dd> @endif
                    <dt>Stored</dt><dd>{{ $substance->stored_at }}@if ($substance->quantity) · {{ $substance->quantity }}@endif</dd>
                    @if ($substance->used_for) <dt>Used for</dt><dd>{{ $substance->used_for }}</dd> @endif
                    <dt>Controls and PPE</dt><dd>{{ $substance->controls ?: '—' }}</dd>
                    <dt>First aid</dt><dd>{{ $substance->first_aid ?: '—' }}</dd>
                    <dt>Responsible</dt><dd>{{ $substance->owner?->name ?? '—' }}</dd>
                    <dt>Last reviewed</dt><dd>{{ $substance->reviewed_on?->format('j M Y') ?? 'Never' }}@unless ($substance->archived_at) · next by @include('substances._review')@endunless</dd>
                </dl>
            </div>
            <x-attachments type="substance" :id="$substance->id" :files="$sheets" title="Safety data sheets" class="attachments-spaced" />
        </div>

        @canany(['substances.edit', 'substances.delete'])
            <aside class="ticket-sidebar">
                @can('substances.edit')
                    @unless ($substance->archived_at)
                        <form method="POST" action="{{ route('substances.reviewed', $substance) }}" class="card">
                            @csrf
                            <h3 class="sub-title">Review</h3>
                            <p class="muted">Checked the data sheet is the latest and the controls are still right?</p>
                            <button type="submit" class="btn btn-primary"><x-icon name="check" :size="16" /> Reviewed today</button>
                        </form>
                    @endunless
                    <form method="POST" action="{{ route('substances.archive', $substance) }}" class="card">
                        @csrf
                        <button type="submit" class="btn">{{ $substance->archived_at ? 'Back in use' : 'No longer kept' }}</button>
                    </form>
                @endcan
                @can('substances.delete')
                    <form method="POST" action="{{ route('substances.destroy', $substance) }}" data-confirm="Delete {{ $substance->name }} and its data sheets? To keep the record, mark it as no longer kept instead.">
                        @csrf @method('DELETE')
                        <button type="submit" class="link-btn danger">Delete</button>
                    </form>
                @endcan
            </aside>
        @endcanany
    </div>
@endsection
