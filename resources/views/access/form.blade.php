@extends('layouts.app')

@section('title', $credential->exists ? 'Edit '.$credential->number : 'Issue a badge or key')

@php
    $chosen = array_map('strval', old('building_ids', $credential->exists ? $credential->buildings->pluck('id')->all() : []));
@endphp

@section('content')
    <a href="{{ route('access.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Access control</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $credential->exists ? 'Edit '.$credential->number : 'Issue a badge or key' }}</h2>
            @if ($credential->exists) <p class="page-sub">@include('access._state')</p> @endif
        </div>
    </div>

    <form method="POST" action="{{ $credential->exists ? route('access.update', $credential) : route('access.store') }}" class="narrow-form">
        @csrf
        @if ($credential->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row">
                <label class="field">
                    <span>Holder</span>
                    <select name="user_id" required>
                        <option value="">Choose…</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('user_id', $credential->user_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Kind</span>
                    <select name="kind" required>
                        @foreach (\App\Models\AccessCredential::KINDS as $value => $label)
                            <option value="{{ $value }}" @selected(old('kind', $credential->kind) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Number</span>
                    <input type="text" name="number" maxlength="50" required value="{{ old('number', $credential->number) }}" placeholder="e.g. B-1042" @error('number') aria-invalid="true" @enderror>
                    @error('number') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Issued on</span>
                    <input type="date" name="issued_on" required max="{{ today()->toDateString() }}" value="{{ old('issued_on', $credential->issued_on?->toDateString()) }}" @error('issued_on') aria-invalid="true" @enderror>
                    @error('issued_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Expires on <small>(optional)</small></span>
                    <input type="date" name="expires_on" value="{{ old('expires_on', $credential->expires_on?->toDateString()) }}" @error('expires_on') aria-invalid="true" @enderror>
                    @error('expires_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <fieldset class="check-list">
                <legend>Opens</legend>
                <label class="check"><input type="checkbox" name="all_buildings" value="1" @checked(old('all_buildings', $credential->all_buildings))> <span><strong>Every building</strong></span></label>
                <div class="people-picks">
                    @foreach ($buildings as $building)
                        <label class="check"><input type="checkbox" name="building_ids[]" value="{{ $building->id }}" @checked(in_array((string) $building->id, $chosen, true))> <span>{{ $building->label() }}</span></label>
                    @endforeach
                </div>
                @error('building_ids') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <label class="field">
                <span>Note <small>(optional)</small></span>
                <input type="text" name="note" maxlength="255" value="{{ old('note', $credential->note) }}" placeholder="e.g. Contractor, until the roof works finish">
                @error('note') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ route('access.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $credential->exists ? 'Save' : 'Issue' }}</button>
        </div>
    </form>

    @if ($credential->exists)
        @can('access.delete')
            <form method="POST" action="{{ route('access.destroy', $credential) }}" data-confirm="Delete {{ $credential->number }} from the records? Use Returned or Lost instead to keep the history.">
                @csrf
                @method('DELETE')
                <p><button type="submit" class="link-btn danger">Delete this record</button></p>
            </form>
        @endcan
    @endif
@endsection
