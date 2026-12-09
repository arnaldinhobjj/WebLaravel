@extends('layouts.app')

@section('title', 'Suggestions')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Suggestions <x-icon name="star" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Ideas to make work better. Vote for the ones you want; the most popular come first, and managers answer each one.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <nav class="tabs" aria-label="Suggestions">
                @foreach (['open' => 'Open', 'closed' => 'Answered'] as $key => $label)
                    <a href="{{ route('suggestions.index', array_filter(['tab' => $key === 'open' ? null : $key])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                        {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            @forelse ($suggestions as $suggestion)
                @php $open = in_array($suggestion->status, \App\Models\Suggestion::TABS['open'], true); @endphp
                <article class="card suggestion" id="suggestion-{{ $suggestion->id }}">
                    <div class="suggestion-votes">
                        @can('suggestions.create')
                            @if ($open)
                                <form method="POST" action="{{ route('suggestions.vote', $suggestion) }}">
                                    @csrf
                                    <button type="submit" @class(['vote-btn', 'is-voted' => $suggestion->voted]) aria-pressed="{{ $suggestion->voted ? 'true' : 'false' }}" title="{{ $suggestion->voted ? 'Take your vote back' : 'Vote for this' }}">
                                        <x-icon name="star" :size="16" /> <span>{{ $suggestion->voters_count }}</span>
                                    </button>
                                </form>
                            @else
                                <span class="vote-btn is-closed"><x-icon name="star" :size="16" /> <span>{{ $suggestion->voters_count }}</span></span>
                            @endif
                        @else
                            <span class="vote-btn is-closed"><x-icon name="star" :size="16" /> <span>{{ $suggestion->voters_count }}</span></span>
                        @endcan
                    </div>
                    <div class="suggestion-main">
                        <header class="handover-head">
                            <strong>{{ $suggestion->title }}</strong>
                            <span @class(['pill', 'status-open' => $suggestion->status === 'new', 'status-waiting' => in_array($suggestion->status, ['reviewing', 'planned'], true), 'pill-pass' => $suggestion->status === 'done', 'pill-fail' => $suggestion->status === 'declined'])>{{ $suggestion->statusLabel() }}</span>
                        </header>
                        <p class="handover-body">{{ $suggestion->body }}</p>
                        <small class="muted">{{ $suggestion->user?->name ?? 'Anonymous' }} · {{ $suggestion->created_at->format('j M Y') }}</small>
                        @if ($suggestion->response)
                            <p class="suggestion-response"><strong>{{ $suggestion->respondedBy?->name ?? 'Manager' }}:</strong> {{ $suggestion->response }}</p>
                        @endif

                        @can('suggestions.edit')
                            <details class="suggestion-answer">
                                <summary class="link-btn small">Answer</summary>
                                <form method="POST" action="{{ route('suggestions.respond', $suggestion) }}" class="field-row field-row-2">
                                    @csrf
                                    <label class="field">
                                        <span>Status</span>
                                        <select name="status">
                                            @foreach (\App\Models\Suggestion::STATUSES as $value => $label)
                                                <option value="{{ $value }}" @selected($suggestion->status === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="field">
                                        <span>Reply <small class="muted">(needed if not going ahead)</small></span>
                                        <input type="text" name="response" maxlength="500" value="{{ $suggestion->response }}">
                                    </label>
                                    <div class="row-actions">
                                        <button type="submit" class="btn btn-sm">Save answer</button>
                                    </div>
                                </form>
                                <form method="POST" action="{{ route('suggestions.destroy', $suggestion) }}" data-confirm="Remove “{{ $suggestion->title }}” and its votes?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link-btn danger small">Remove</button>
                                </form>
                            </details>
                        @endcan
                    </div>
                </article>
            @empty
                <div class="empty-state">
                    <x-icon name="star" :size="28" />
                    <p><strong>{{ $tab === 'open' ? 'No open suggestions. Be the first.' : 'Nothing answered yet.' }}</strong></p>
                </div>
            @endforelse
        </div>

        @can('suggestions.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('suggestions.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Make a suggestion</h3>
                    <label class="field">
                        <span>Idea</span>
                        <input type="text" name="title" maxlength="120" required value="{{ old('title') }}" placeholder="e.g. Covered bike shelter by the gatehouse" @error('title') aria-invalid="true" @enderror>
                        @error('title') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Why it would help</span>
                        <textarea name="body" rows="5" maxlength="1000" required @error('body') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                        @error('body') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="check">
                        <input type="checkbox" name="anonymous" value="1" @checked(old('anonymous'))>
                        <span>Post anonymously <small class="muted">(your name isn’t kept)</small></span>
                    </label>
                    <button type="submit" class="btn btn-primary">Post suggestion</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
