@extends('layouts.app')

@section('title', 'In/out board')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">In/out board</h2>
            <p class="page-sub">Where everyone is. Approved leave shows on its own; say where you are below.</p>
        </div>
    </div>

    <nav class="tabs desk-days" aria-label="Day">
        @foreach ($days as $option)
            <a href="{{ route('whereabouts.index', ['date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>
                {{ $option->isToday() ? 'Today' : ($option->isTomorrow() ? 'Tomorrow' : $option->format('D j')) }}
            </a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <p class="whereabouts-counts">
                @foreach (['office' => 'in the office', 'site' => 'on another site', 'home' => 'at home', 'leave' => 'on leave', 'out' => 'out', 'unknown' => 'not set'] as $key => $label)
                    @if ($counts->get($key)) <span class="pill whereabouts-{{ $key }}">{{ $counts->get($key) }} {{ $label }}</span> @endif
                @endforeach
            </p>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Name</th><th>{{ $day->isToday() ? 'Today' : $day->format('l j M') }}</th><th>Note</th></tr></thead>
                    <tbody>
                        @foreach ($board as $row)
                            <tr @class(['is-muted' => $row['status'] === 'unknown', 'is-current' => $row['user']->id === auth()->id()])>
                                <td class="nowrap">{{ $row['user']->name }}</td>
                                <td class="nowrap"><span class="whereabouts-dot whereabouts-{{ $row['status'] }}"></span> {{ $row['label'] }}</td>
                                <td>{{ $row['note'] ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <aside class="ticket-sidebar">
            <form method="POST" action="{{ route('whereabouts.update') }}" class="card">
                @csrf
                @method('PUT')
                <input type="hidden" name="on_date" value="{{ $day->toDateString() }}">
                <h3 class="sub-title">{{ $day->isToday() ? 'Where are you today?' : 'Where will you be '.$day->format('l').'?' }}</h3>
                <div class="check-list">
                    @foreach (\App\Models\Whereabouts::STATUSES as $value => $label)
                        <label class="check"><input type="radio" name="status" value="{{ $value }}" required @checked(old('status', $mine['status'] ?? null) === $value)> {{ $label }}</label>
                    @endforeach
                </div>
                <label class="field">
                    <span>Note <small class="muted">(optional)</small></span>
                    <input type="text" name="note" maxlength="120" value="{{ old('note', $mine['note'] ?? '') }}" placeholder="e.g. Back at 2pm, at Warehouse B">
                </label>
                @error('on_date') <p class="field-error">{{ $message }}</p> @enderror
                <button type="submit" class="btn btn-primary">Save</button>
            </form>
            @if (in_array($mine['status'] ?? 'unknown', array_keys(\App\Models\Whereabouts::STATUSES), true))
                <form method="POST" action="{{ route('whereabouts.clear') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="on_date" value="{{ $day->toDateString() }}">
                    <p><button type="submit" class="link-btn small">Clear my entry for this day</button></p>
                </form>
            @endif
        </aside>
    </div>
@endsection
