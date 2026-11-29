@extends('layouts.app')

@section('title', $folder ? $folder->name.' · Workspace Files' : 'Workspace Files')

@php
    $parent = $folder && ! $folder->isRoot() ? $folder->parent : null;
@endphp

@section('content')
    <div class="finder-window card">
        @include('files.partials.finder-sidebar', ['current' => $folder === null ? 'top' : ($folder->isPersonal() ? 'mine' : 'library')])

        <div class="finder-main">
            {{-- Toolbar: back, where you are, and what you can do here --}}
            <div class="finder-toolbar">
                @if ($folder)
                    <a href="{{ $parent ? route('workspace.folder', $parent) : route('workspace.index') }}" class="tool-btn" title="Back">
                        <x-icon name="arrow-left" :size="18" /><span class="sr-only">Back</span>
                    </a>
                @endif
                <nav class="finder-path" aria-label="Folder path">
                    <a href="{{ route('workspace.index') }}">Workspace Files</a>
                    @foreach ($ancestry as $step)
                        <span aria-hidden="true">›</span>
                        @if ($loop->last)
                            <strong aria-current="page">{{ $step->name }}</strong>
                        @else
                            <a href="{{ route('workspace.folder', $step) }}">{{ $step->name }}</a>
                        @endif
                    @endforeach
                </nav>
                <div class="finder-actions">
                    @if ($newIn->isNotEmpty())
                        <details class="menu finder-new">
                            <summary class="btn">New</summary>
                            <div class="menu-list finder-new-menu">
                                @foreach ($newIn as $target)
                                    <form method="POST" action="{{ route('files.folders.store', $target) }}" class="finder-new-folder">
                                        @csrf
                                        <label for="new-folder-{{ $target->id }}">{{ $folder ? 'New folder' : 'New folder in '.($target->isPersonal() ? 'My files' : $target->name) }}</label>
                                        <span class="inline-form">
                                            <input id="new-folder-{{ $target->id }}" type="text" name="name" required maxlength="120" placeholder="Folder name">
                                            <button type="submit" class="btn btn-primary">Create</button>
                                        </span>
                                    </form>
                                @endforeach
                                @if ($folder && $can['upload'])
                                    <label for="finder-upload" class="menu-item"><x-icon name="plus" :size="16" /> Upload files…</label>
                                @endif
                            </div>
                        </details>
                    @endif
                    @if ($folder && ($canManageAccess || (! $folder->isRoot() && ($can['edit'] || $can['delete']))))
                        <details class="menu inline-menu">
                            <summary class="btn" aria-label="More for folder {{ $folder->name }}">…</summary>
                            <div class="menu-list file-menu">
                                @if ($canManageAccess)
                                    <a href="{{ route('files.access.edit', $folder) }}" class="menu-item">Who has access</a>
                                @endif
                                @if (! $folder->isRoot() && $can['edit'])
                                    <form method="POST" action="{{ route('files.folders.rename', $folder) }}" class="inline-form">
                                        @csrf @method('PATCH')
                                        <label class="sr-only" for="folder-rename">New name</label>
                                        <input id="folder-rename" type="text" name="name" value="{{ $folder->name }}" required maxlength="120">
                                        <button type="submit" class="btn">Rename</button>
                                    </form>
                                @endif
                                @if (! $folder->isRoot() && $can['delete'])
                                    <form method="POST" action="{{ route('files.folders.destroy', $folder) }}" data-confirm="Move the folder “{{ $folder->name }}” and everything in it to the trash?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="menu-item danger">Delete folder</button>
                                    </form>
                                @endif
                            </div>
                        </details>
                    @endif
                </div>
            </div>

            @if ($errors->any())
                <div class="yaml-errors-box" role="alert">
                    <ul class="yaml-errors">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            {{-- The icons. Dropping files anywhere here uploads them into this folder.
                 The upload form stays outside so the file menus' forms aren't nested in it. --}}
            @if ($folder && $can['upload'])
                <form method="POST" action="{{ route('files.upload', $folder) }}" enctype="multipart/form-data" id="finder-upload-form" hidden>@csrf</form>
            @endif
            <div class="finder-grid-wrap" @if ($folder && $can['upload']) data-drop-zone @endif>
                @if ($folder && $can['upload'])
                    <input type="file" name="files[]" multiple class="sr-only" data-drop-input id="finder-upload" form="finder-upload-form">
                @endif

                <ul class="finder-grid" aria-label="{{ $folder ? 'Contents of '.$folder->name : 'Workspace Files' }}">
                    @foreach ($areas ?? [] as $area)
                        <li>
                            <a href="{{ route('workspace.folder', $area) }}" class="finder-item">
                                @include('files.partials.folder-icon', ['tone' => $area->isPersonal() ? 'personal' : 'shared'])
                                <span class="finder-name">{{ $area->isPersonal() ? 'My files' : $area->name }}</span>
                            </a>
                        </li>
                    @endforeach
                    @foreach ($children as $child)
                        <li>
                            <a href="{{ route('workspace.folder', $child) }}" class="finder-item">
                                @include('files.partials.folder-icon', ['tone' => $folder?->isRoot() && ! $folder->isPersonal() && $child->access->isNotEmpty() ? 'locked' : 'normal'])
                                <span class="finder-name">{{ $child->name }}</span>
                            </a>
                        </li>
                    @endforeach
                    @foreach ($files as $file)
                        <li class="finder-cell" id="file-{{ $file->id }}">
                            <a href="{{ route('files.preview', $file) }}" class="finder-item" title="{{ $file->name }}">
                                @include('files.partials.file-icon', ['file' => $file])
                                <span class="finder-name">{{ $file->name }}</span>
                            </a>
                            <details class="menu inline-menu finder-item-menu">
                                <summary aria-label="More for {{ $file->name }}">…</summary>
                                <div class="menu-list file-menu">
                                    <a href="{{ route('files.download', $file) }}" class="menu-item">Download</a>
                                    <a href="{{ route('files.history', $file) }}" class="menu-item">Version history @if ($file->versions_count > 1)<span class="pill">v{{ $file->versions_count }}</span>@endif</a>
                                    @if ($can['edit'])
                                        <form method="POST" action="{{ route('files.rename', $file) }}" class="inline-form">
                                            @csrf @method('PATCH')
                                            <label class="sr-only" for="rename-{{ $file->id }}">New name</label>
                                            <input id="rename-{{ $file->id }}" type="text" name="name" value="{{ $file->name }}" required maxlength="120">
                                            <button type="submit" class="btn">Rename</button>
                                        </form>
                                        @if ($moveTargets->isNotEmpty())
                                            <form method="POST" action="{{ route('files.move', $file) }}" class="inline-form">
                                                @csrf @method('PATCH')
                                                <label class="sr-only" for="move-{{ $file->id }}">Move to</label>
                                                <select id="move-{{ $file->id }}" name="folder_id">
                                                    @foreach ($moveTargets as $targetId => $targetPath)
                                                        <option value="{{ $targetId }}">{{ $targetPath }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="btn">Move</button>
                                            </form>
                                        @endif
                                    @endif
                                    @if ($can['delete'])
                                        <form method="POST" action="{{ route('files.destroy', $file) }}" data-confirm="Move “{{ $file->name }}” to the trash?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="menu-item danger">Move to trash</button>
                                        </form>
                                    @endif
                                </div>
                            </details>
                        </li>
                    @endforeach
                </ul>

                @if ($folder && $children->isEmpty() && $files->isEmpty())
                    <p class="finder-empty muted">This folder is empty.@if ($can['upload']) Drop files here, or <label for="finder-upload"><u>choose files</u></label>.@endif</p>
                @elseif (! $folder && empty($areas))
                    <p class="finder-empty muted">You don’t have access to any files yet.</p>
                @endif

                @if ($folder && $can['upload'])
                    <p class="finder-hint muted small">Drop files anywhere here to upload them, or <label for="finder-upload"><u>choose files</u></label>. Up to {{ \App\Services\Files\FileStore::setting('files.max_mb') }} MB each; a file with the same name becomes a new version.</p>
                @endif
            </div>

            <p class="finder-status muted small">
                @if ($folder)
                    {{ $children->count() }} {{ Str::plural('folder', $children->count()) }}, {{ $files->count() }} {{ Str::plural('file', $files->count()) }}
                    @if ($folder->isPersonal())
                        · Only you can see these. Using {{ $usage >= 1048576 ? number_format($usage / 1048576, 1).' MB' : ($usage >= 1024 ? number_format($usage / 1024).' KB' : $usage.' B') }} of {{ \App\Services\Files\FileStore::setting('files.personal_quota_mb') }} MB.
                    @endif
                @endif
            </p>
        </div>
    </div>
@endsection
