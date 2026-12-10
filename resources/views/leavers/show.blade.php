@extends('layouts.app')

@section('title', 'Leaver: '.($checklist->user?->name ?? 'former member of staff'))

@php
    $done = $checklist->items->whereNotNull('done_at')->count();
    $total = $checklist->items->count();
@endphp

@section('content')
    <div class="page-head">
        <div>
            <p class="muted small"><a href="{{ route('leavers.index') }}">Leavers</a></p>
            <h2 class="section-title">{{ $checklist->user?->name ?? 'Former member of staff' }}</h2>
            <p class="page-sub">{{ $checklist->leaves_on->isPast() && ! $checklist->leaves_on->isToday() ? 'Left' : 'Last day' }} {{ $checklist->leaves_on->format('l j F Y') }} · {{ $done }} of {{ $total }} done</p>
        </div>
    </div>

    <h3 class="sub-title">Still to hand back</h3>
    @if ($holdings === [])
        <p class="muted">Nothing on the registers: no keys, equipment on loan, locker, parking permit or badges.</p>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <tbody>
                    @foreach ($holdings as $holding)
                        <tr>
                            <td class="nowrap">{{ $holding['what'] }}</td>
                            <td class="wide-cell">
                                @can($holding['can'])
                                    <a href="{{ $holding['url'] }}">{{ $holding['detail'] }}</a>
                                @else
                                    {{ $holding['detail'] }}
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="sub-title">Checklist</h3>
    <div class="card">
        <progress class="onboarding-progress is-wide" max="{{ $total }}" value="{{ $done }}" aria-label="{{ $done }} of {{ $total }} tasks done"></progress>
        <ul class="plain-list onboarding-items">
            @foreach ($checklist->items as $item)
                <li id="item-{{ $item->id }}" @class(['is-done' => $item->done_at])>
                    @can('onboarding.edit')
                        <form method="POST" action="{{ route('leavers.toggle', [$checklist, $item]) }}">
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
        <form method="POST" action="{{ route('leavers.destroy', $checklist) }}" data-confirm="Remove this checklist?" class="danger-zone">
            @csrf
            @method('DELETE')
            <button type="submit" class="link-btn danger small">Remove checklist</button>
        </form>
    @endcan
@endsection
