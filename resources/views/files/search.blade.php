@extends('layouts.app')

@section('title', 'Search files')

@section('content')
    <div class="finder-window card">
        @include('files.partials.finder-sidebar', ['current' => 'search'])

        <div class="finder-main">
            <div class="finder-toolbar">
                <a href="{{ route('workspace.index') }}" class="tool-btn" title="Back"><x-icon name="arrow-left" :size="18" /><span class="sr-only">Back</span></a>
                <nav class="finder-path" aria-label="Folder path">
                    <a href="{{ route('workspace.index') }}">Workspace Files</a>
                    <span aria-hidden="true">›</span>
                    <strong aria-current="page">{{ $term === '' ? 'Search' : 'Results for “'.$term.'”' }}</strong>
                </nav>
            </div>

            <div class="finder-grid-wrap">
                @if ($folders->isEmpty() && $files->isEmpty())
                    <p class="finder-empty muted">{{ $term === '' ? 'Type in the search box to find files and folders.' : 'Nothing you can see matches.' }}</p>
                @else
                    <ul class="finder-grid" aria-label="Search results">
                        @foreach ($folders as $match)
                            <li>
                                <a href="{{ route('workspace.folder', $match) }}" class="finder-item">
                                    @include('files.partials.folder-icon', ['tone' => 'normal'])
                                    <span class="finder-name">{{ $match->name }}</span>
                                    <span class="finder-meta muted">{{ $match->parent?->path() }}</span>
                                </a>
                            </li>
                        @endforeach
                        @foreach ($files as $match)
                            <li>
                                <a href="{{ route('files.preview', $match) }}" class="finder-item">
                                    @include('files.partials.file-icon', ['file' => $match])
                                    <span class="finder-name">{{ $match->name }}</span>
                                    <span class="finder-meta muted">{{ $match->folder->path() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
@endsection
