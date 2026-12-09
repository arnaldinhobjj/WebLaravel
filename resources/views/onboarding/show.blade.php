@extends('layouts.app')

@section('title', 'Onboarding: '.($checklist->user?->name ?? 'new starter'))

@php
    $done = $checklist->items->whereNotNull('done_at')->count();
    $total = $checklist->items->count();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <p class="muted small"><a href="{{ route('onboarding.index') }}">Onboarding</a></p>
            <h2 class="section-title">{{ $checklist->user?->name ?? 'Former member of staff' }}</h2>
            <p class="page-sub">First day {{ $checklist->starts_on->format('l j F Y') }} · {{ $done }} of {{ $total }} done</p>
        </div>
    </div>

    <div class="card">
        <progress class="onboarding-progress is-wide" max="{{ $total }}" value="{{ $done }}" aria-label="{{ $done }} of {{ $total }} tasks done"></progress>
        <ul class="plain-list onboarding-items">
            @foreach ($checklist->items as $item)
                <li id="item-{{ $item->id }}" @class(['is-done' => $item->done_at])>
                    @can('onboarding.edit')
                        <form method="POST" action="{{ route('onboarding.toggle', [$checklist, $item]) }}">
                            @csrf
                            <button type="submit" class="onboarding-tick" aria-pressed="{{ $item->done_at ? 'true' : 'false' }}" title="{{ $item->done_at ? 'Mark as not done' : 'Mark as done' }}">
                                @if ($item->done_at) <x-icon name="check" :size="14" /> @endif
                            </button>
                        </form>
                    @else
                        <span class="onboarding-tick" aria-hidden="true">@if ($item->done_at) <x-icon name="check" :size="14" /> @endif</span>
                    @endcan
                    <span class="onboarding-title">{{ $item->title }}</span>
                    @if ($item->done_at)
                        <small class="muted">{{ $item->doneBy?->name ?? 'Someone' }} · {{ $item->done_at->format('j M, H:i') }}</small>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>

    @can('onboarding.edit')
        <form method="POST" action="{{ route('onboarding.destroy', $checklist) }}" data-confirm="Remove this checklist?" class="danger-zone">
            @csrf
            @method('DELETE')
            <button type="submit" class="link-btn danger small">Remove checklist</button>
        </form>
    @endcan
@endsection
