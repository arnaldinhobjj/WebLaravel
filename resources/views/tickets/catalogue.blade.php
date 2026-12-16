@extends('layouts.app')

@section('title', 'Request catalogue')

@section('content')
    <a href="{{ route('tickets.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Tickets</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Request catalogue</h2>
            <p class="page-sub">Forms people pick from when they open a ticket, such as “New starter laptop” or “Key request”, each with its own questions. The answers go into the ticket.</p>
        </div>
    </div>

    <div class="saved-replies-layout">
        <div class="saved-replies-list">
            @forelse ($types as $type)
                <div class="card saved-reply">
                    <p>
                        <strong>{{ $type->name }}</strong>
                        @unless ($type->is_active) <span class="pill">Off</span> @endunless
                    </p>
                    <p class="muted small">{{ \App\Models\Ticket::CATEGORIES[$type->category] ?? $type->category }} · {{ $type->priority->label() }} priority · {{ count($type->fields ?? []) }} {{ \Illuminate\Support\Str::plural('question', count($type->fields ?? [])) }}</p>
                    @if ($type->description) <p class="small">{{ $type->description }}</p> @endif
                    <a href="{{ route('tickets.catalogue.edit', $type) }}" class="link-btn">Edit</a>
                </div>
            @empty
                <div class="empty-state">
                    <p><strong>No forms yet.</strong></p>
                    <p>Add one and it appears at the top of the New ticket page.</p>
                </div>
            @endforelse
        </div>

        <form method="POST" action="{{ $editing ? route('tickets.catalogue.update', $editing) : route('tickets.catalogue.store') }}" class="card saved-reply-form">
            @csrf
            @if ($editing) @method('PUT') @endif
            <h3 class="sub-title">{{ $editing ? "Edit “{$editing->name}”" : 'New form' }}</h3>
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" maxlength="80" required placeholder="e.g. New starter laptop" value="{{ old('name', $editing?->name) }}" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Short description <small>(optional)</small></span>
                <input type="text" name="description" maxlength="300" value="{{ old('description', $editing?->description) }}">
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Category</span>
                    <select name="category">
                        @foreach (\App\Models\Ticket::CATEGORIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('category', $editing?->category ?? 'general') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">
                    <span>Priority</span>
                    <select name="priority">
                        @foreach (\App\Enums\TicketPriority::cases() as $case)
                            <option value="{{ $case->value }}" @selected(old('priority', $editing?->priority->value ?? 'normal') === $case->value)>{{ $case->label() }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <label class="field">
                <span>Questions, one a line</span>
                <textarea name="fields" rows="8" maxlength="5000" placeholder="Who is starting | text | required&#10;Start date | date | required&#10;Laptop | choice | Standard, Developer | required&#10;Needs a phone | yes/no" @error('fields') aria-invalid="true" @enderror>{{ old('fields', $editing?->fieldsAsText()) }}</textarea>
                @error('fields') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <p class="muted small">Write <code>Question | type</code>, then <code>| required</code> if it must be answered. Types: @foreach (\App\Models\TicketRequestType::FIELD_TYPES as $typeName => $meaning)<code>{{ $typeName }}</code> {{ mb_strtolower($meaning) }}@if (! $loop->last), @else.@endif @endforeach A choice lists its options after the type, separated by commas.</p>
            <label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> Show it on the New ticket page</label>
            <div class="form-actions">
                @if ($editing) <a href="{{ route('tickets.catalogue.index') }}" class="btn">Cancel</a> @endif
                <button type="submit" class="btn btn-primary">{{ $editing ? 'Save form' : 'Add form' }}</button>
            </div>
        </form>
    </div>
@endsection
