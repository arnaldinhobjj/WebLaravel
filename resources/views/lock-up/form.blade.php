@extends('layouts.app')

@section('title', 'Lock up '.$building->name)

@section('content')
    <a href="{{ route('lock-up.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lock-up checks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Lock up {{ $building->name }}</h2>
            <p class="page-sub">Tick each point once it’s secure. Leave a point unticked if it isn’t, and say what’s wrong.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('lock-up.store', $building) }}" class="narrow-form">
        @csrf
        <div class="card">
            @if ($points->isEmpty())
                <p class="notice">There’s nothing on the checklist for this building yet, so just say whether the alarm is set.</p>
            @else
                <fieldset class="check-list">
                    <legend>Checklist</legend>
                    @foreach ($points as $point)
                        <div class="lockup-point">
                            <label class="check"><input type="hidden" name="secure[{{ $point->id }}]" value="0"><input type="checkbox" name="secure[{{ $point->id }}]" value="1" @checked(old('secure.'.$point->id))> {{ $point->name }}</label>
                            <input type="text" name="note[{{ $point->id }}]" maxlength="300" value="{{ old('note.'.$point->id) }}" placeholder="What’s wrong? (optional)" aria-label="Note for {{ $point->name }}">
                            @error('note.'.$point->id) <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </fieldset>
            @endif
            <label class="check"><input type="hidden" name="alarm_set" value="0"><input type="checkbox" name="alarm_set" value="1" @checked(old('alarm_set'))> Alarm set</label>
            <label class="field">
                <span>Anything else <small class="muted">(optional)</small></span>
                <textarea name="notes" rows="3" maxlength="1000">{{ old('notes') }}</textarea>
                @error('notes') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">Record lock-up</button>
        </div>
    </form>
@endsection
