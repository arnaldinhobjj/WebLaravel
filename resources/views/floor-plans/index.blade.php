@extends('layouts.app')

@section('title', 'Floor plans')

@section('content')
    <a href="{{ route('desks.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Desks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Floor plans</h2>
            <p class="page-sub">Book a desk or find a room from a map of the floor.</p>
        </div>
    </div>

    <div class="saved-replies-layout">
        <div class="saved-replies-list">
            @forelse ($plans as $plan)
                <a href="{{ route('floor-plans.show', $plan) }}" class="card request-type">
                    <strong>{{ $plan->name }}</strong>
                    <span class="muted small">{{ $plan->building?->name ?? 'No building' }} · {{ $plan->desks_count }} {{ Str::plural('desk', $plan->desks_count) }} · {{ $plan->rooms_count }} {{ Str::plural('room', $plan->rooms_count) }}</span>
                </a>
            @empty
                <div class="empty-state">
                    <p><strong>No floor plans yet.</strong></p>
                    <p>@can('desks.edit') Upload a picture of a floor, then pin desks and rooms on it. @else Ask whoever looks after desks to add one. @endcan</p>
                </div>
            @endforelse
        </div>

        @can('desks.edit')
            <form method="POST" action="{{ route('floor-plans.store') }}" enctype="multipart/form-data" class="card saved-reply-form">
                @csrf
                <h3 class="sub-title">New floor plan</h3>
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="80" required placeholder="e.g. Building C, first floor" value="{{ old('name') }}" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $building)
                            <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Picture of the floor (PNG, JPG or WebP)</span>
                    <input type="file" name="image" accept="image/png,image/jpeg,image/webp" required @error('image') aria-invalid="true" @enderror>
                    @error('image') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <div class="form-actions"><button type="submit" class="btn btn-primary">Add floor plan</button></div>
            </form>
        @endcan
    </div>
@endsection
