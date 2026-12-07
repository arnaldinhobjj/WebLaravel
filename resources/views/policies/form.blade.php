@extends('layouts.app')

@section('title', $policy->exists ? 'Edit policy' : 'New policy')

@section('content')
    <a href="{{ $policy->exists ? route('policies.show', $policy) : route('policies.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $policy->exists ? $policy->title : 'Policies' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $policy->exists ? 'Edit policy' : 'New policy' }}</h2>
            <p class="page-sub">
                @if ($policy->exists)
                    Changing the text publishes version {{ $policy->version + 1 }} and asks everyone to confirm it again. Changing only the title, summary, owner or audience doesn’t.
                @else
                    Everyone it is for will be asked to read and confirm it.
                @endif
            </p>
        </div>
    </div>

    <form method="POST" action="{{ $policy->exists ? route('policies.update', $policy) : route('policies.store') }}" class="narrow-form">
        @csrf
        @if ($policy->exists) @method('PUT') @endif
        <div class="card">
            <label class="field">
                <span>Title</span>
                <input type="text" name="title" maxlength="160" required value="{{ old('title', $policy->title) }}" placeholder="e.g. Lone working" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Summary <small>(optional)</small></span>
                <input type="text" name="summary" maxlength="300" value="{{ old('summary', $policy->summary) }}">
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>For</span>
                    <select name="tag_id">
                        <option value="">Everyone</option>
                        @foreach ($tags as $tag)
                            <option value="{{ $tag->id }}" @selected((string) old('tag_id', $policy->tag_id) === (string) $tag->id)>People tagged {{ $tag->name }}</option>
                        @endforeach
                    </select>
                    @error('tag_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Owner <small>(optional)</small></span>
                    <select name="owner_id">
                        <option value="">—</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $policy->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Text <small>(a blank line starts a new paragraph)</small></span>
                <textarea name="body" rows="16" maxlength="50000" required @error('body') aria-invalid="true" @enderror>{{ old('body', $policy->body) }}</textarea>
                @error('body') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @if ($policy->exists)
                <label class="field">
                    <span>What changed <small>(shown to people asked to confirm again)</small></span>
                    <input type="text" name="changes" maxlength="300" value="{{ old('changes') }}" placeholder="e.g. Check-in every 2 hours instead of 4">
                </label>
            @endif
        </div>
        <div class="form-actions">
            <a href="{{ $policy->exists ? route('policies.show', $policy) : route('policies.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $policy->exists ? 'Save' : 'Publish' }}</button>
        </div>
    </form>
@endsection
