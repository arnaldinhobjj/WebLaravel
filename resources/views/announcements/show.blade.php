@extends('layouts.app')

@section('title', $announcement->title)

@section('content')
    <a href="{{ route('announcements.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Announcements</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $announcement->title }}</h2>
            <p class="page-sub">
                {{ $announcement->author?->name ?? 'Someone' }} · {{ $announcement->created_at->format('j M Y, H:i') }} · {{ $announcement->audienceLabel() }}
                @if ($announcement->expires_on) · {{ $announcement->hasExpired() ? 'Expired' : 'Shows until' }} {{ $announcement->expires_on->format('j M Y') }} @endif
            </p>
        </div>
        <div class="page-head-actions">
            @if ($canManage)
                <a href="{{ route('announcements.edit', $announcement) }}" class="btn">Edit</a>
            @endif
            @unless ($readByMe)
                <form method="POST" action="{{ route('announcements.read', $announcement) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary"><x-icon name="check" :size="16" /> Got it</button>
                </form>
            @endunless
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card prose">{!! nl2br(e($announcement->body)) !!}</div>
        </div>
        @if ($readers !== null)
            <aside class="ticket-sidebar">
                <div class="card">
                    <h3 class="sub-title">Read by {{ $readers[0]->count() }} of {{ $readers[0]->count() + $readers[1]->count() }}</h3>
                    @if ($readers[1]->isNotEmpty())
                        <p class="muted small">Not yet:</p>
                        <ul class="plain-list">
                            @foreach ($readers[1] as $person)
                                <li>{{ $person->name }}</li>
                            @endforeach
                        </ul>
                    @else
                        <p class="muted">Everyone has read it.</p>
                    @endif
                </div>
                @can('announcements.delete')
                    <form method="POST" action="{{ route('announcements.destroy', $announcement) }}" data-confirm="Remove “{{ $announcement->title }}”?">
                        @csrf
                        @method('DELETE')
                        <p><button type="submit" class="link-btn danger">Remove this announcement</button></p>
                    </form>
                @endcan
            </aside>
        @endif
    </div>
@endsection
