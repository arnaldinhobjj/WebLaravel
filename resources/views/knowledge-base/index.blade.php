@extends('layouts.app')

@section('title', 'Knowledge base')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Knowledge base</h2>
            <p class="page-sub">How-to guides for common questions. Search here first; if nothing answers it, raise a ticket.</p>
        </div>
        @if ($mayWrite)
            <div class="page-head-actions">
                <a href="{{ route('kb.create') }}" class="btn btn-primary">Write an article</a>
            </div>
        @endif
    </div>

    <form method="GET" action="{{ route('kb.index') }}" class="filters">
        <label class="field-inline directory-search">
            <span class="sr-only">Search the knowledge base</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $search }}" placeholder="e.g. reset password, printer" autocomplete="off">
        </label>
        @if ($categories->isNotEmpty())
            <label class="field-inline">
                <span class="sr-only">Category</span>
                <select name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $name)
                        <option value="{{ $name }}" @selected($category === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <button type="submit" class="btn">Search</button>
    </form>

    <div class="ticket-layout">
        <div>
            @if ($articles->isEmpty())
                <div class="empty-state">
                    <p><strong>{{ $search !== '' || $category !== '' ? 'No articles match.' : 'No articles yet.' }}</strong></p>
                    @can('tickets.create')
                        <p><a href="{{ route('tickets.create') }}">Raise a ticket</a> and someone will help.</p>
                    @endcan
                </div>
            @else
                @foreach ($articles->groupBy('category') as $name => $group)
                    <h3 class="sub-title">{{ $name }}</h3>
                    <div class="card">
                        <ul class="plain-list">
                            @foreach ($group as $article)
                                <li>
                                    <a href="{{ route('kb.show', $article) }}"><strong>{{ $article->title }}</strong></a>
                                    @if ($article->summary) <div class="muted small">{{ $article->summary }}</div> @endif
                                    @if ($article->helpful_count + $article->unhelpful_count > 0)
                                        <div class="muted small">{{ $article->helpful_count }} of {{ $article->helpful_count + $article->unhelpful_count }} found it helpful</div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
                {{ $articles->links() }}
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($popular->isNotEmpty())
                <div class="card">
                    <h3 class="sub-title">Most read</h3>
                    <ol class="plain-list">
                        @foreach ($popular as $article)
                            <li><a href="{{ route('kb.show', $article) }}">{{ $article->title }}</a></li>
                        @endforeach
                    </ol>
                </div>
            @endif
            @if ($drafts->isNotEmpty())
                <div class="card">
                    <h3 class="sub-title">Drafts</h3>
                    <ul class="plain-list">
                        @foreach ($drafts as $draft)
                            <li><a href="{{ route('kb.show', $draft) }}">{{ $draft->title }}</a> <span class="muted small">· {{ $draft->category }}, {{ $draft->updated_at->format('j M') }}</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
@endsection
