@extends('layouts.app')

@section('title', 'New ticket')

@section('search')
    @include('tickets.partials.search')
@endsection

@section('content')
    <a href="{{ route('tickets.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Tickets</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $requestType ? $requestType->name : 'New ticket' }}</h2>
            <p class="page-sub">{{ $requestType?->description ?: 'Describe the problem or request. You can change any of this later.' }}</p>
        </div>
        @can('tickets.catalogue')
            <a href="{{ route('tickets.catalogue.index') }}" class="btn">Request catalogue</a>
        @endcan
    </div>

    @if ($requestTypes->isNotEmpty() && ! $requestType)
        <nav class="request-catalogue" aria-label="Common requests">
            @foreach ($requestTypes as $type)
                <a href="{{ route('tickets.create', ['type' => $type->id]) }}" class="card request-type">
                    <strong>{{ $type->name }}</strong>
                    @if ($type->description) <span class="muted small">{{ $type->description }}</span> @endif
                </a>
            @endforeach
        </nav>
        <p class="muted small">Or describe anything else below.</p>
    @elseif ($requestType)
        <p><a href="{{ route('tickets.create') }}" class="link-btn">Choose a different request</a></p>
    @endif

    <form method="POST" action="{{ route('tickets.store') }}" class="card ticket-form" enctype="multipart/form-data" novalidate>
        @csrf
        @if ($requestType)
            <input type="hidden" name="request_type_id" value="{{ $requestType->id }}">
        @endif

        <label class="field">
            <span>Subject</span>
            <input type="text" name="subject" maxlength="160" required autofocus
                   value="{{ old('subject', $prefill['subject'] ?? $requestType?->name ?? '') }}" @error('subject') aria-invalid="true" @enderror>
            @error('subject') <p class="field-error">{{ $message }}</p> @enderror
        </label>

        @can('knowledge_base.view')
            <div class="kb-suggest" data-kb-suggest="{{ route('kb.suggest') }}" aria-live="polite" hidden>
                <p class="kb-suggest-title"><x-icon name="search" :size="15" /> These articles might answer it</p>
                <ul class="plain-list"></ul>
            </div>
        @endcan

        <div class="field-row">
            <label class="field">
                <span>Category</span>
                <select name="category" required>
                    @foreach (\App\Models\Ticket::CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected(old('category', $prefill['category'] ?? $requestType?->category ?? 'general') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category') <p class="field-error">{{ $message }}</p> @enderror
            </label>

            <label class="field">
                <span>Priority</span>
                <select name="priority" required>
                    @foreach (\App\Enums\TicketPriority::cases() as $case)
                        <option value="{{ $case->value }}" @selected(old('priority', $prefill['priority'] ?? $requestType?->priority->value ?? 'normal') === $case->value)>{{ $case->label() }}</option>
                    @endforeach
                </select>
                @error('priority') <p class="field-error">{{ $message }}</p> @enderror
            </label>

            <label class="field">
                <span>Needed by <small>(optional)</small></span>
                <input type="date" name="due_on" value="{{ old('due_on', $prefill['due_on'] ?? '') }}" min="{{ today()->toDateString() }}" @error('due_on') aria-invalid="true" @enderror>
                @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
            </label>

            @can('tickets.assign')
            <label class="field">
                <span>Assignee <small>(optional)</small></span>
                <select name="assignee_id">
                    <option value="">Unassigned</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected((string) old('assignee_id') === (string) $user->id)>{{ $user->name }}@if ($workload[$user->id] ?? 0) ({{ $workload[$user->id] }} active)@endif</option>
                    @endforeach
                </select>
                @error('assignee_id') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @endcan
        </div>

        @if ($requestType)
            @foreach ($requestType->fields ?? [] as $index => $field)
                <label class="field">
                    <span>{{ $field['label'] }} @unless ($field['required']) <small>(optional)</small> @endunless</span>
                    @switch($field['type'])
                        @case('long')
                            <textarea name="answers[{{ $index }}]" rows="4" maxlength="5000" @required($field['required'])>{{ old("answers.{$index}") }}</textarea>
                            @break
                        @case('choice')
                        @case('yes/no')
                            <select name="answers[{{ $index }}]" @required($field['required'])>
                                <option value="">Choose…</option>
                                @foreach ($field['type'] === 'choice' ? array_combine($field['options'], $field['options']) : ['yes' => 'Yes', 'no' => 'No'] as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected(old("answers.{$index}") === (string) $optionValue)>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                            @break
                        @default
                            <input type="{{ ['number' => 'number', 'date' => 'date'][$field['type']] ?? 'text' }}" name="answers[{{ $index }}]" value="{{ old("answers.{$index}") }}" @if ($field['type'] === 'text') maxlength="500" @endif @required($field['required'])>
                    @endswitch
                    @error("answers.{$index}") <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endforeach
        @endif

        <label class="field">
            <span>{{ $requestType ? 'Anything else' : 'Description' }} @if ($requestType) <small>(optional)</small> @endif</span>
            <textarea name="description" rows="{{ $requestType ? 4 : 8 }}" @unless ($requestType) required @endunless placeholder="What happened, where, and what you need." @error('description') aria-invalid="true" @enderror>{{ old('description', $prefill['description'] ?? '') }}</textarea>
            @error('description') <p class="field-error">{{ $message }}</p> @enderror
        </label>

        <label class="field">
            <span>Attach files <small>(optional)</small></span>
            <input type="file" name="files[]" multiple class="file-picker" data-photo-markup>
            @error('files') <p class="field-error">{{ $message }}</p> @enderror
            @error('files.*') <p class="field-error">{{ $message }}</p> @enderror
        </label>

        <div class="form-actions">
            <a href="{{ route('tickets.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary"><x-icon name="plus" :size="16" /> Create ticket</button>
        </div>
    </form>
@endsection
