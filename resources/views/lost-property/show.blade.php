@extends('layouts.app')

@section('title', $item->reference())

@section('content')
    <a href="{{ route('lost-property.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lost property</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $item->reference() }} {{ $item->description }}</h2>
            <p class="page-sub">{{ $item->categoryLabel() }} · {{ $item->statusLabel() }}</p>
        </div>
    </div>

    @if ($item->isPastHold())
        <p class="notice notice-warning">Held since {{ $item->found_at->format('j M Y') }}; the {{ \App\Models\LostItem::HOLD_DAYS }}-day hold ended on {{ $item->holdEndsOn()->format('j M Y') }}, so it can be disposed of.</p>
    @endif

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="profile-facts">
                    <dt>Found</dt><dd>{{ $item->found_at->format('j M Y, H:i') }}</dd>
                    <dt>Where</dt><dd>{{ $item->place() }}</dd>
                    <dt>Kept in</dt><dd>{{ $item->kept_in ?? '—' }}</dd>
                    <dt>Logged by</dt><dd>{{ $item->loggedBy?->name ?? '—' }}</dd>
                    @if ($item->status === 'held')
                        <dt>Hold until</dt><dd>{{ $item->holdEndsOn()->format('j M Y') }}</dd>
                    @else
                        <dt>{{ $item->status === 'returned' ? 'Returned' : 'Disposed of' }}</dt>
                        <dd>{{ $item->closed_at?->format('j M Y, H:i') }}{{ $item->returned_to ? ' to '.$item->returned_to : '' }} by {{ $item->closedBy?->name ?? 'someone' }}{{ $item->outcome_note ? ' · '.$item->outcome_note : '' }}</dd>
                    @endif
                </dl>
            </div>
        </div>
        <aside class="ticket-sidebar">
            @if ($item->status === 'held')
                @can('lost_property.edit')
                    <form method="POST" action="{{ route('lost-property.close', $item) }}" class="card">
                        @csrf
                        <input type="hidden" name="outcome" value="returned">
                        <h3 class="sub-title">Give it back</h3>
                        <label class="field">
                            <span>To</span>
                            <input type="text" name="returned_to" maxlength="120" required value="{{ old('returned_to') }}" placeholder="Name of the owner" @error('returned_to') aria-invalid="true" @enderror>
                            @error('returned_to') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small>(optional)</small></span>
                            <input type="text" name="outcome_note" maxlength="200" value="{{ old('outcome_note') }}" placeholder="e.g. Checked their badge">
                        </label>
                        <button type="submit" class="btn btn-primary">Returned</button>
                    </form>
                    @if ($item->isPastHold())
                        <form method="POST" action="{{ route('lost-property.close', $item) }}" data-confirm="Dispose of {{ $item->reference() }}?">
                            @csrf
                            <input type="hidden" name="outcome" value="disposed">
                            <p><button type="submit" class="link-btn danger">Dispose of it</button></p>
                        </form>
                    @endif
                    @error('outcome') <p class="field-error">{{ $message }}</p> @enderror
                @endcan
            @endif
            @can('lost_property.delete')
                <form method="POST" action="{{ route('lost-property.destroy', $item) }}" data-confirm="Remove {{ $item->reference() }} from the log?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove from the log</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
