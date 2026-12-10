@extends('layouts.app')

@section('title', $article->title)

@section('content')
    <a href="{{ route('kb.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Knowledge base</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $article->title }}</h2>
            <p class="page-sub">
                <a href="{{ route('kb.index', ['category' => $article->category]) }}">{{ $article->category }}</a>
                · updated {{ $article->updated_at->format('j M Y') }}@if ($article->updatedBy) by {{ $article->updatedBy->name }}@endif
            </p>
        </div>
        @if ($mayEdit || $mayDelete)
            <div class="page-head-actions">
                @if ($mayEdit)
                    <a href="{{ route('kb.edit', $article) }}" class="btn">Edit</a>
                @endif
                @if ($mayDelete)
                    <form method="POST" action="{{ route('kb.destroy', $article) }}" class="inline-form" data-confirm="Delete this article?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="link-btn danger">Delete</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    @unless ($article->is_published)
        <p class="notice">This is a draft. Only people who write articles can see it.</p>
    @endunless

    <div class="ticket-layout">
        <div>
            @if ($article->summary)
                <p class="page-sub">{{ $article->summary }}</p>
            @endif
            <article class="card policy-body">
                @foreach (preg_split('/\R{2,}/', trim($article->body)) as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </article>

            @if ($article->is_published)
                <div class="card" id="feedback">
                    <form method="POST" action="{{ route('kb.vote', $article) }}" class="inline-form">
                        @csrf
                        <span>Did this help?</span>
                        <button type="submit" name="helpful" value="1" @class(['btn', 'btn-sm', 'btn-primary' => $myVote === true]) @if ($myVote === true) aria-pressed="true" @endif>Yes</button>
                        <button type="submit" name="helpful" value="0" @class(['btn', 'btn-sm', 'btn-primary' => $myVote === false]) @if ($myVote === false) aria-pressed="true" @endif>No</button>
                    </form>
                    @if ($myVote === false)
                        @can('tickets.create')
                            <p class="muted small">Still stuck? <a href="{{ route('tickets.create') }}">Raise a ticket</a>.</p>
                        @endcan
                    @endif
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="facts">
                    <div><dt>Written by</dt><dd>{{ $article->author?->name ?? '—' }}</dd></div>
                    <div><dt>Read</dt><dd>{{ $article->view_count }} {{ str('time')->plural($article->view_count) }}</dd></div>
                    <div><dt>Helpful</dt><dd>{{ $article->helpful_count + $article->unhelpful_count > 0 ? $article->helpful_count.' yes, '.$article->unhelpful_count.' no' : 'No votes yet' }}</dd></div>
                </dl>
            </div>
            @if ($related->isNotEmpty())
                <div class="card">
                    <h3 class="sub-title">Also in {{ $article->category }}</h3>
                    <ul class="plain-list">
                        @foreach ($related as $other)
                            <li><a href="{{ route('kb.show', $other) }}">{{ $other->title }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
@endsection
