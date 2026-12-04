@extends('layouts.app')

@section('title', $announcement->exists ? 'Edit announcement' : 'New announcement')

@section('content')
    <a href="{{ $announcement->exists ? route('announcements.show', $announcement) : route('announcements.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $announcement->exists ? $announcement->title : 'Announcements' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $announcement->exists ? 'Edit announcement' : 'New announcement' }}</h2>
            <p class="page-sub">It shows on everyone’s home screen until they mark it read.</p>
        </div>
    </div>

    <form method="POST" action="{{ $announcement->exists ? route('announcements.update', $announcement) : route('announcements.store') }}" class="narrow-form">
        @csrf
        @if ($announcement->exists) @method('PUT') @endif
        <div class="card">
            <label class="field">
                <span>Title</span>
                <input type="text" name="title" maxlength="160" required value="{{ old('title', $announcement->title) }}" placeholder="e.g. Fire drill on Thursday at 11:00" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Message</span>
                <textarea name="body" rows="8" maxlength="10000" required @error('body') aria-invalid="true" @enderror>{{ old('body', $announcement->body) }}</textarea>
                @error('body') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>For</span>
                    <select name="tag_id">
                        <option value="">Everyone</option>
                        @foreach ($tags as $tag)
                            <option value="{{ $tag->id }}" @selected((string) old('tag_id', $announcement->tag_id) === (string) $tag->id)>People tagged {{ $tag->name }}</option>
                        @endforeach
                    </select>
                    @error('tag_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Show until <small>(optional)</small></span>
                    <input type="date" name="expires_on" value="{{ old('expires_on', $announcement->expires_on?->toDateString()) }}" @error('expires_on') aria-invalid="true" @enderror>
                    @error('expires_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </div>
        <div class="form-actions">
            <a href="{{ $announcement->exists ? route('announcements.show', $announcement) : route('announcements.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $announcement->exists ? 'Save' : 'Post' }}</button>
        </div>
    </form>
@endsection
