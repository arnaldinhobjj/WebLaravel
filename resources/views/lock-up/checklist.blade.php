@extends('layouts.app')

@section('title', 'Lock-up checklist')

@section('content')
    <a href="{{ route('lock-up.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lock-up checks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Lock-up checklist</h2>
            <p class="page-sub">One point a line, in the order they’re walked. Points for every building come first, then the building’s own. Changing the list doesn’t change past lock-ups.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('lock-up.checklist.save') }}" class="narrow-form">
        @csrf
        @method('PUT')
        <div class="card">
            <label class="field">
                <span>Every building</span>
                <textarea name="points[all]" rows="6" placeholder="e.g. Fire exits closed and barred">{{ old('points.all', $points->get('all')) }}</textarea>
                @error('points.all') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @foreach ($buildings as $building)
                <label class="field">
                    <span>{{ $building->name }} only <small class="muted">(optional)</small></span>
                    <textarea name="points[{{ $building->id }}]" rows="4">{{ old('points.'.$building->id, $points->get((string) $building->id)) }}</textarea>
                    @error('points.'.$building->id) <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endforeach
            <button type="submit" class="btn btn-primary">Save checklist</button>
        </div>
    </form>
@endsection
