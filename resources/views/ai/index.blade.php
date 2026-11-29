@extends('layouts.app')

@section('title', $conversation?->title ?? 'AI')

@push('head')
    {{-- The chat gets the whole width: start with the sidebar closed (not remembered). --}}
    <script>document.documentElement.classList.add('sidebar-collapsed');</script>
@endpush

@section('content')
    <div class="ai-layout">
        {{-- Saved chats --}}
        <nav class="ai-chats" aria-label="Your chats">
            <a href="{{ route('ai.index') }}" class="ai-new-chat"><x-icon name="plus" :size="18" /> New chat</a>
            <p class="ai-chats-label">Recents</p>
            <ul data-ai-chat-list>
                @forelse ($conversations as $chat)
                    <li><a href="{{ route('ai.index', ['c' => $chat->id]) }}" @class(['is-active' => $conversation?->is($chat)])>{{ $chat->title ?? 'New chat' }}</a></li>
                @empty
                    <li class="muted small ai-no-chats">No chats yet.</li>
                @endforelse
            </ul>
        </nav>

        {{-- The conversation --}}
        <section class="ai-chat" aria-label="Chat"
                 data-ai-chat
                 data-conversation-id="{{ $conversation?->id }}"
                 data-system-prompt="{{ $settings->system_prompt }}"
                 data-create-url="{{ route('ai.conversations.store') }}"
                 data-save-url="{{ url('/ai/conversations') }}/{id}/messages"
                 data-run-url="{{ url('/ai/skills') }}/{name}/run"
                 data-recipe-url="{{ url('/ai/recipes') }}/{name}"
                 data-file-raw-url="{{ url('/files') }}/{id}/view"
                 data-image-store-url="{{ route('ai.images.store') }}"
                 data-image-url="{{ url('/ai/images') }}/{id}"
                 @if ($task?->isActive())
                     data-task-url="{{ route('ai.tasks.show', $task) }}"
                     data-task-cancel-url="{{ route('ai.tasks.cancel', $task) }}"
                     data-last-message-id="{{ $lastMessageId }}"
                 @endif>
            <script type="application/json" data-ai-history>@json($history)</script>
            <script type="application/json" data-ai-skills>@json($skills)</script>
            {{-- Your connections, with keys, for your own browser only. --}}
            <script type="application/json" data-ai-connections>@json($browserConnections)</script>

            <div class="ai-chat-head">
                @if ($conversation)
                    <details class="menu inline-menu ai-chat-menu">
                        <summary aria-label="{{ $conversation->title ?? 'New chat' }}: chat options">
                            <span class="ai-chat-title">{{ $conversation->title ?? 'New chat' }}</span>
                            <x-icon name="chevron-right" :size="14" class="ai-chevron" />
                        </summary>
                        <div class="menu-list">
                            <form method="POST" action="{{ route('ai.conversations.rename', $conversation) }}" class="inline-form">
                                @csrf @method('PATCH')
                                <label class="sr-only" for="chat-title">Chat name</label>
                                <input id="chat-title" type="text" name="title" value="{{ $conversation->title }}" required maxlength="120">
                                <button type="submit" class="btn btn-primary">Rename</button>
                            </form>
                            <hr>
                            <form method="POST" action="{{ route('ai.conversations.destroy', $conversation) }}" data-confirm="Delete this chat?">
                                @csrf @method('DELETE')
                                <button type="submit" class="menu-item ai-delete-chat"><x-icon name="trash" :size="16" /> Delete</button>
                            </form>
                        </div>
                    </details>
                @else
                    <span class="ai-chat-title">New chat</span>
                @endif
                <a href="{{ route('ai.setup') }}" class="ai-head-link"><x-icon name="settings" :size="16" /> Setup</a>
            </div>

            <ol class="ai-messages" data-ai-messages aria-live="polite"></ol>
            <p class="ai-empty muted" data-ai-empty @if ($history->isNotEmpty()) hidden @endif>
                @if ($connection)
                    Ask anything. Type <kbd>/</kbd> to use a Fort Vale skill or recipe.
                @else
                    <a href="{{ route('ai.setup') }}">Add an AI</a> (local or cloud), then start chatting.
                @endif
            </p>
            <p class="field-error" data-ai-error hidden></p>
            @if ($task?->isActive())
                <div class="ai-task-note" role="status" data-ai-task>
                    <span class="ai-task-spinner" aria-hidden="true"></span>
                    <span data-ai-task-text>{{ match (true) { $task->isWaitingBehindAnother() => 'Waiting for your other AI tasks to finish…', $task->status === \App\Models\AiTask::QUEUED => 'Starting…', $task->status === \App\Models\AiTask::STOPPING => 'Stopping… finishing what the AI was doing.', default => 'Your AI is working on this report…' } }} You can watch here; when it’s done, it’s saved in My files and you can carry on chatting.</span>
                    <button type="button" class="btn" data-ai-task-stop>Stop</button>
                </div>
            @endif

            <form class="ai-skill-form card" data-skill-form hidden></form>

            <div class="ai-compose-wrap">
                <div class="ai-attach-menu card" data-ai-attach-menu hidden>
                    <button type="button" class="ai-attach-choice" data-ai-attach-computer><x-icon name="monitor" :size="16" /> From your computer</button>
                    <button type="button" class="ai-attach-choice" data-ai-attach-fortvale hidden><x-icon name="folder" :size="16" /> From Fort Vale Files</button>
                </div>
                <div class="ai-file-picker card" data-ai-file-picker hidden>
                    <label class="sr-only" for="ai-file-search">Search Fort Vale Files</label>
                    <input id="ai-file-search" type="search" placeholder="Search Fort Vale Files" autocomplete="off" data-ai-file-search>
                    <ul class="ai-file-results" data-ai-file-results aria-label="Files"></ul>
                </div>
                <div class="ai-skill-menu card" data-skill-menu hidden>
                    <p class="ai-skill-menu-head muted small" data-skill-menu-head>Skills and recipes</p>
                    <ul id="skill-list" data-skill-list role="listbox" aria-label="Skills"></ul>
                </div>
                <ul class="ai-attachments ai-pending" data-ai-pending aria-label="Attached files" hidden></ul>
                <form class="ai-compose" data-ai-form>
                    <button type="button" class="ai-attach" data-ai-attach aria-expanded="false" title="Add files"><x-icon name="plus" :size="18" /><span class="sr-only">Add files</span></button>
                    <input type="file" multiple hidden data-ai-file-input>
                    <label class="sr-only" for="ai-input">Message</label>
                    <textarea id="ai-input" rows="1" placeholder="{{ $conversation ? 'Reply…' : 'Message your AI…' }}" data-ai-input
                              aria-describedby="ai-compose-hint" aria-controls="skill-list" aria-autocomplete="list"></textarea>
                    <button type="submit" class="btn btn-primary ai-send" data-ai-send><x-icon name="arrow-left" :size="18" class="ai-send-icon" /><span class="sr-only">Send</span></button>
                    <button type="button" class="btn ai-stop" data-ai-stop hidden>Stop</button>
                </form>
                <div class="ai-compose-foot">
                    <p id="ai-compose-hint" class="ai-compose-hint">Type <kbd>/</kbd> for skills<span class="sr-only">: keep typing to narrow them down, ↑ ↓ to choose, Enter to pick. Enter sends, Shift+Enter adds a line.</span> · <a href="{{ route('ai.skills') }}">All skills</a></p>
                    <label class="ai-connection-pick">
                        <span class="sr-only">Talking to</span>
                        <select data-ai-connection>
                            @forelse ($connections as $option)
                                <option value="{{ $option->id }}" @selected($connection?->is($option))>{{ $option->name }}{{ $option->model ? ' · '.$option->model : '' }}</option>
                            @empty
                                <option value="">No AI connected yet</option>
                            @endforelse
                        </select>
                    </label>
                </div>
            </div>
        </section>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('vendor/marked/marked.umd.js') }}?v=18.2.0" defer></script>
    <script src="{{ asset('vendor/dompurify/purify.min.js') }}?v=3.4.17" defer></script>
    <script src="{{ asset('js/markdown.js') }}?v={{ filemtime(public_path('js/markdown.js')) }}" defer></script>
    <script src="{{ asset('js/ai-chat.js') }}?v={{ filemtime(public_path('js/ai-chat.js')) }}" defer></script>
@endpush
