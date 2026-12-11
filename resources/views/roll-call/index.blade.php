@extends('layouts.app')

@section('title', 'Fire roll call')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Fire roll call</h2>
            <p class="page-sub">When the alarm sounds, start a roll call on your phone. It lists everyone who may be on site: staff in the office or who haven’t said where they are today, and the visitors and contractors signed in. Tick people off at the assembly point.</p>
        </div>
        @can('roll_call.create')
            <a href="{{ route('roll-call.sheet') }}" class="btn"><x-icon name="printer" :size="16" /> Print who may be on site</a>
        @endcan
    </div>

    @if ($open)
        <div class="card notice">
            <p><strong>{{ \App\Models\RollCall::KINDS[$open->kind] }} roll call running</strong> since {{ $open->started_at->format('H:i') }}. <a href="{{ route('roll-call.show', $open) }}">Open it</a></p>
        </div>
    @else
        @can('roll_call.create')
            <form method="POST" action="{{ route('roll-call.store') }}" class="card" id="start">
                @csrf
                <h3 class="sub-title">Start a roll call</h3>
                <fieldset class="field">
                    <legend>Is this a drill?</legend>
                    @foreach (\App\Models\RollCall::KINDS as $key => $label)
                        <label class="check"><input type="radio" name="kind" value="{{ $key }}" @checked(old('kind', 'drill') === $key)> {{ $label }}</label>
                    @endforeach
                    @error('kind') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <button type="submit" class="btn btn-primary">Start roll call</button>
            </form>
        @endcan
    @endif

    <h3 class="sub-title">Past roll calls</h3>
    @if ($rollCalls->isEmpty())
        <div class="empty-state"><p><strong>No roll calls taken yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>When</th><th>Kind</th><th>Took</th><th>Accounted for</th><th>Started by</th></tr></thead>
                <tbody>
                    @foreach ($rollCalls as $rollCall)
                        <tr>
                            <td class="nowrap"><a href="{{ route('roll-call.show', $rollCall) }}">{{ $rollCall->started_at->format('D j M Y, H:i') }}</a></td>
                            <td><span @class(['pill', 'pill-fail' => $rollCall->kind === 'real'])>{{ \App\Models\RollCall::KINDS[$rollCall->kind] }}</span></td>
                            <td>{{ $rollCall->minutes() }} min</td>
                            <td>
                                {{ $rollCall->entries_count - $rollCall->missing_count }} of {{ $rollCall->entries_count }}
                                @if ($rollCall->missing_count > 0) <span class="due-badge is-overdue">{{ $rollCall->missing_count }} missing</span> @endif
                            </td>
                            <td>{{ $rollCall->startedBy?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $rollCalls->links() }}
    @endif
@endsection
