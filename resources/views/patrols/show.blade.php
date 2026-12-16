@extends('layouts.app')

@section('title', $patrol->route->name.' patrol')

@php
    $checkedCount = $patrol->route->checkpoints->filter(fn ($checkpoint) => $checks->has($checkpoint->id))->count();
@endphp

@section('content')
    <a href="{{ route('patrols.routes.show', $patrol->route) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $patrol->route->name }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $patrol->route->name }} patrol</h2>
            <p class="page-sub">
                {{ $patrol->user?->name ?? 'Someone' }} · started {{ $patrol->started_at->format('D j M, H:i') }}
                @if ($patrol->finished_at)
                    · finished {{ $patrol->finished_at->format('H:i') }} @include('patrols._result')
                @else
                    · <strong>{{ $checkedCount }} of {{ $patrol->route->checkpoints->count() }}</strong> checked
                @endif
            </p>
        </div>
    </div>

    <ol class="card patrol-checkpoints">
        @foreach ($patrol->route->checkpoints as $checkpoint)
            @php $check = $checks->get($checkpoint->id); @endphp
            <li id="checkpoint-{{ $checkpoint->id }}" @class(['patrol-checkpoint', 'is-checked' => $check !== null, 'is-problem' => $check?->problem, 'is-missed' => $check === null && $patrol->finished_at !== null])>
                <span class="patrol-step" aria-hidden="true">
                    @if ($check) <x-icon name="check" :size="14" /> @else {{ $loop->iteration }} @endif
                </span>
                <div class="patrol-body">
                    <strong>{{ $checkpoint->name }}</strong>
                    @if ($check)
                        <span class="muted small">{{ $check->checked_at->format('H:i') }}@if ($check->mapUrl()) · <a href="{{ $check->mapUrl() }}" target="_blank" rel="noopener noreferrer">where</a>@endif</span>
                        @if ($check->problem) <span class="pill pill-fail">Problem</span> @endif
                        @if ($check->note) <p class="patrol-note">{{ $check->note }}</p> @endif
                        @if ($check->problem)
                            @can('incidents.create')
                                <a class="small" href="{{ route('incidents.create', ['title' => mb_substr($checkpoint->name.': '.$check->note, 0, 160), 'location' => $checkpoint->name, 'building' => $patrol->route->building_id, 'description' => 'Found on the '.$patrol->route->name.' patrol at '.$check->checked_at->format('H:i, j M Y').":\n".$check->note]) }}">Report as an incident</a>
                            @endcan
                        @endif
                    @elseif ($patrol->finished_at)
                        <span class="pill pill-fail">Missed</span>
                    @elseif ($canWalk)
                        <form method="POST" action="{{ route('patrols.check', $patrol) }}" class="patrol-form" data-geo-form>
                            @csrf
                            <input type="hidden" name="checkpoint_id" value="{{ $checkpoint->id }}">
                            <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="accuracy">
                            <label class="sr-only" for="note-{{ $checkpoint->id }}">Note for {{ $checkpoint->name }}</label>
                            <input id="note-{{ $checkpoint->id }}" type="text" name="note" maxlength="500" placeholder="Note (optional)" value="{{ (string) old('checkpoint_id') === (string) $checkpoint->id ? old('note') : '' }}">
                            <label class="check"><input type="checkbox" name="problem" value="1" @checked((string) old('checkpoint_id') === (string) $checkpoint->id && old('problem'))> <span>Something’s wrong</span></label>
                            <button type="submit" class="btn btn-sm btn-primary"><x-icon name="check" :size="14" /> Checked</button>
                            @error('note.'.$checkpoint->id) <p class="field-error">{{ $message }}</p> @enderror
                        </form>
                    @endif
                </div>
            </li>
        @endforeach
        @foreach ($patrol->checks->whereNull('patrol_checkpoint_id') as $check)
            <li @class(['patrol-checkpoint', 'is-checked', 'is-problem' => $check->problem])>
                <span class="patrol-step" aria-hidden="true"><x-icon name="check" :size="14" /></span>
                <div class="patrol-body">
                    <strong>{{ $check->checkpoint_name }}</strong> <span class="muted small">{{ $check->checked_at->format('H:i') }} · no longer on the route</span>
                    @if ($check->note) <p class="patrol-note">{{ $check->note }}</p> @endif
                </div>
            </li>
        @endforeach
    </ol>
    @error('checkpoint_id') <p class="field-error">{{ $message }}</p> @enderror

    @if ($canWalk)
        <form method="POST" action="{{ route('patrols.finish', $patrol) }}" @if ($checkedCount < $patrol->route->checkpoints->count()) data-confirm="{{ $patrol->route->checkpoints->count() - $checkedCount }} checkpoints aren’t checked. Finish anyway? They will count as missed." @endif>
            @csrf
            <button type="submit" class="btn btn-primary">Finish patrol</button>
        </form>
    @endif
@endsection
