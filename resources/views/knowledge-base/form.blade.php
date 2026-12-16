@extends('layouts.app')

@section('title', $article->exists ? 'Edit article' : 'Write an article')

@section('content')
    <a href="{{ $article->exists ? route('kb.show', $article) : route('kb.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $article->exists ? $article->title : 'Knowledge base' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $article->exists ? 'Edit article' : 'Write an article' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $article->exists ? route('kb.update', $article) : route('kb.store') }}" class="narrow-form">
        @csrf
        @if ($article->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Title</span>
                    <input type="text" name="title" maxlength="160" required value="{{ old('title', $article->title) }}" placeholder="e.g. Connect to the Wi-Fi on your phone" @error('title') aria-invalid="true" @enderror>
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Category</span>
                    <input type="text" name="category" maxlength="60" required list="kb-categories" value="{{ old('category', $article->category) }}" placeholder="e.g. IT" @error('category') aria-invalid="true" @enderror>
                    <datalist id="kb-categories">
                        @foreach ($categories as $name)
                            <option value="{{ $name }}">
                        @endforeach
                    </datalist>
                    @error('category') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Show as help on <small class="muted">(optional)</small></span>
                <select name="help_for" @error('help_for') aria-invalid="true" @enderror>
                    <option value="">Not shown as page help</option>
                    @foreach (\App\Services\Workspace::helpAreas() as $area => $areaLabel)
                        <option value="{{ $area }}" @selected(old('help_for', $article->help_for) === $area)>{{ $areaLabel }}</option>
                    @endforeach
                </select>
                <small class="muted">Published articles appear under the ? button on that page.</small>
                @error('help_for') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Summary <small class="muted">(optional, shown in the list)</small></span>
                <input type="text" name="summary" maxlength="300" value="{{ old('summary', $article->summary) }}" @error('summary') aria-invalid="true" @enderror>
                @error('summary') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Article <small class="muted">(a blank line starts a new paragraph)</small></span>
                <textarea name="body" rows="16" maxlength="50000" required @error('body') aria-invalid="true" @enderror>{{ old('body', $article->body) }}</textarea>
                @error('body') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <input type="hidden" name="is_published" value="0">
            <label class="check"><input type="checkbox" name="is_published" value="1" @checked(old('is_published', $article->exists ? $article->is_published : true))> Published (untick to keep it as a draft only writers see)</label>
            <button type="submit" class="btn btn-primary">{{ $article->exists ? 'Save' : 'Save article' }}</button>
        </div>
    </form>
@endsection
