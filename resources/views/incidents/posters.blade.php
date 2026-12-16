@extends('layouts.app')

@section('title', 'Near-miss QR posters')

@section('content')
    <a href="{{ route('incidents.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Incidents</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Near-miss QR posters</h2>
            <p class="page-sub">Put a poster up where people work. Anyone who scans it can report a near miss or hazard there without signing in or giving their name. You get a bell message for each report.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($points->isEmpty())
                <div class="empty-state"><p><strong>No posters yet.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Where</th><th>Building</th><th>Made</th><th><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($points as $point)
                                <tr>
                                    <td><a href="{{ route('incidents.posters.show', $point) }}">{{ $point->name }}</a></td>
                                    <td>{{ $point->building?->name ?? '—' }}</td>
                                    <td>{{ $point->created_at->format('j M Y') }}</td>
                                    <td><div class="visitor-actions">
                                        <a href="{{ route('incidents.posters.show', $point) }}" class="link-btn small">Print</a>
                                        <form method="POST" action="{{ route('incidents.posters.destroy', $point) }}" data-confirm="Stop the poster at {{ $point->name }} working?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-btn danger small">Remove</button>
                                        </form>
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <aside class="ticket-sidebar">
            <form method="POST" action="{{ route('incidents.posters.store') }}" class="card">
                @csrf
                <h3 class="sub-title">Make a poster</h3>
                <label class="field">
                    <span>Where it goes</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name') }}" placeholder="e.g. Warehouse B, loading bay" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}">{{ $building->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn btn-primary">Make poster</button>
            </form>
        </aside>
    </div>
@endsection
