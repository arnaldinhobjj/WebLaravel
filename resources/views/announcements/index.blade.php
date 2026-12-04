@extends('layouts.app')

@section('title', 'Announcements')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Announcements <x-icon name="bell" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Notices for everyone, or for the people with one of your tags. Mark each one read once you’ve taken it in.</p>
        </div>
        <div class="page-head-actions">
            @can('announcements.edit')
                <a href="{{ route('announcements.index', $showExpired ? [] : ['expired' => 1]) }}" class="btn">{{ $showExpired ? 'Hide expired' : 'Show expired' }}</a>
            @endcan
            @can('announcements.create')
                <a href="{{ route('announcements.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New announcement</a>
            @endcan
        </div>
    </div>

    @if ($announcements->isEmpty())
        <div class="empty-state">
            <x-icon name="bell" :size="28" />
            <p><strong>No announcements.</strong></p>
        </div>
    @else
        <div class="announcement-list">
            @foreach ($announcements as $announcement)
                <article @class(['card', 'announcement', 'is-unread' => ! $announcement->read_by_me])>
                    <div class="announcement-head">
                        <h3><a href="{{ route('announcements.show', $announcement) }}">{{ $announcement->title }}</a></h3>
                        @unless ($announcement->read_by_me)
                            <form method="POST" action="{{ route('announcements.read', $announcement) }}">
                                @csrf
                                <button type="submit" class="btn btn-primary"><x-icon name="check" :size="16" /> Got it</button>
                            </form>
                        @endunless
                    </div>
                    <p class="muted small">
                        {{ $announcement->author?->name ?? 'Someone' }} · {{ $announcement->created_at->format('j M Y') }} · {{ $announcement->audienceLabel() }}
                        @if ($announcement->expires_on) · {{ $announcement->hasExpired() ? 'Expired' : 'Until' }} {{ $announcement->expires_on->format('j M Y') }} @endif
                    </p>
                    <div class="prose">{!! nl2br(e(str($announcement->body)->limit(400))) !!}</div>
                </article>
            @endforeach
        </div>
        {{ $announcements->links() }}
    @endif
@endsection
