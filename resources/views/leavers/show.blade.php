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
        @php($interview = $checklist->exitInterview)
        <h3 class="sub-title" id="exit-interview">Exit interview <small class="muted">(HR only)</small></h3>
        <form method="POST" action="{{ route('leavers.exit-interview.save', $checklist) }}" class="card ticket-form">
            @csrf
            @method('PUT')
            @if ($interview)
                <p class="muted small">Held {{ $interview->held_on->format('j M Y') }}@if ($interview->heldBy) by {{ $interview->heldBy->name }}@endif.</p>
            @endif
            <label class="field">
                <span>Held on</span>
                <input type="date" name="held_on" required max="{{ today()->toDateString() }}" value="{{ old('held_on', $interview?->held_on->toDateString() ?? today()->toDateString()) }}" @error('held_on', 'exit') aria-invalid="true" @enderror>
                @error('held_on', 'exit') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @php($ticked = $errors->hasBag('exit') ? (array) old('reasons', []) : ($interview?->reasons ?? []))
            <fieldset class="field">
                <legend>Why they’re leaving</legend>
                @foreach (\App\Models\ExitInterview::REASONS as $value => $label)
                    <label class="check"><input type="checkbox" name="reasons[]" value="{{ $value }}" @checked(in_array($value, $ticked, true))> {{ $label }}</label>
                @endforeach
                @error('reasons', 'exit') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <fieldset class="field">
                <legend>Would they come back?</legend>
                @foreach (\App\Models\ExitInterview::WOULD_RETURN as $value => $label)
                    <label class="check"><input type="radio" name="would_return" value="{{ $value }}" @checked(old('would_return', $interview?->would_return) === $value)> {{ $label }}</label>
                @endforeach
                @error('would_return', 'exit') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <label class="field">
                <span>What else they said</span>
                <textarea name="comments" rows="4" maxlength="5000">{{ old('comments', $interview?->comments) }}</textarea>
            </label>
            <button type="submit" class="btn btn-primary">{{ $interview ? 'Update exit interview' : 'Save exit interview' }}</button>
        </form>
    @endcan

    @can('onboarding.edit')
        <form method="POST" action="{{ route('leavers.destroy', $checklist) }}" data-confirm="Remove this checklist?" class="danger-zone">
            @csrf
            @method('DELETE')
            <button type="submit" class="link-btn danger small">Remove checklist</button>
        </form>
    @endcan
@endsection
