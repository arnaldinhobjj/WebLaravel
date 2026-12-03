@extends('layouts.app')

@section('title', 'Saved replies')

@section('content')
    <a href="{{ route('tickets.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Tickets</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Saved replies <x-icon name="message" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Text you use often. Insert it from the reply box on any ticket, then change what you need before posting. Only you see your saved replies.</p>
        </div>
    </div>

    <div class="saved-replies-layout">
        <div class="saved-replies-list">
            @forelse ($replies as $reply)
                <details class="card saved-reply" @if ($errors->any() && (string) old('editing') === (string) $reply->id) open @endif>
                    <summary>
                        <strong>{{ $reply->name }}</strong>
                        <span class="muted saved-reply-preview">{{ \Illuminate\Support\Str::limit($reply->body, 90) }}</span>
                    </summary>
                    <form method="POST" action="{{ route('tickets.replies.update', $reply) }}" class="saved-reply-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="editing" value="{{ $reply->id }}">
                        <label class="field">
                            <span>Name</span>
                            <input type="text" name="name" maxlength="80" required value="{{ (string) old('editing') === (string) $reply->id ? old('name') : $reply->name }}">
                        </label>
                        <label class="field">
                            <span>Text</span>
                            <textarea name="body" rows="5" maxlength="5000" required>{{ (string) old('editing') === (string) $reply->id ? old('body') : $reply->body }}</textarea>
                        </label>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Save changes</button>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('tickets.replies.destroy', $reply) }}" class="saved-reply-delete">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-btn danger">Delete “{{ $reply->name }}”</button>
                    </form>
                </details>
            @empty
                <div class="empty-state">
                    <x-icon name="message" :size="40" />
                    <p><strong>No saved replies yet.</strong></p>
                    <p>Add one, then pick it under “Insert saved reply” when you answer a ticket.</p>
                </div>
            @endforelse
        </div>

        <form method="POST" action="{{ route('tickets.replies.store') }}" class="card saved-reply-form">
            @csrf
            <h3 class="sub-title">New saved reply</h3>
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" maxlength="80" required placeholder="e.g. Waiting for a part" value="{{ old('editing') ? '' : old('name') }}" @if (! old('editing')) @error('name') aria-invalid="true" @enderror @endif>
                @if (! old('editing')) @error('name') <p class="field-error">{{ $message }}</p> @enderror @endif
            </label>
            <label class="field">
                <span>Text</span>
                <textarea name="body" rows="6" maxlength="5000" required placeholder="Hi {requester}, …">{{ old('editing') ? '' : old('body') }}</textarea>
                @if (! old('editing')) @error('body') <p class="field-error">{{ $message }}</p> @enderror @endif
            </label>
            <p class="muted saved-reply-help">
                Filled in for each ticket:
                @foreach (\App\Models\SavedReply::PLACEHOLDERS as $placeholder => $meaning)
                    <code>{{ $placeholder }}</code> {{ $meaning }}@if (! $loop->last), @else.@endif
                @endforeach
            </p>
            <button type="submit" class="btn btn-primary"><x-icon name="plus" :size="16" /> Add saved reply</button>
        </form>
    </div>
@endsection
