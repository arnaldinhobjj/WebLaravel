@extends('layouts.app')

@section('title', $patrolRoute->exists ? 'Edit '.$patrolRoute->name : 'New patrol route')

@section('content')
    <a href="{{ $patrolRoute->exists ? route('patrols.routes.show', $patrolRoute) : route('patrols.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $patrolRoute->exists ? $patrolRoute->name : 'Patrols' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $patrolRoute->exists ? 'Edit route' : 'New patrol route' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $patrolRoute->exists ? route('patrols.routes.update', $patrolRoute) : route('patrols.routes.store') }}" class="narrow-form">
        @csrf
        @if ($patrolRoute->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="120" required value="{{ old('name', $patrolRoute->name) }}" placeholder="e.g. Perimeter round" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">Whole site</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', $patrolRoute->building_id) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Walk every (hours) <small>(optional)</small></span>
                    <input type="number" name="every_hours" min="1" max="720" value="{{ old('every_hours', $patrolRoute->every_hours) }}" @error('every_hours') aria-invalid="true" @enderror>
                    @error('every_hours') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Description <small>(optional)</small></span>
                <input type="text" name="description" maxlength="255" value="{{ old('description', $patrolRoute->description) }}">
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Checkpoints <small>(one per line, in the order they are walked)</small></span>
                <textarea name="checkpoints" rows="8" required placeholder="North gate&#10;Car park&#10;Loading bay" @error('checkpoints') aria-invalid="true" @enderror>{{ old('checkpoints', $patrolRoute->exists ? $patrolRoute->checkpoints->pluck('name')->implode("\n") : '') }}</textarea>
                @if ($patrolRoute->exists) <small class="muted">Checkpoints you keep keep their history; renaming one starts a new one.</small> @endif
                @error('checkpoints') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $patrolRoute->exists ? route('patrols.routes.show', $patrolRoute) : route('patrols.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $patrolRoute->exists ? 'Save' : 'Add route' }}</button>
        </div>
    </form>
@endsection
