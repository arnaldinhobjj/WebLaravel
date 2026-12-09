@extends('layouts.app')

@section('title', 'Cleaning')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Cleaning <x-icon name="list-checks" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Areas cleaned daily, weekly or monthly. Sign an area off when it is done; overdue areas are listed first.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $overdue > 0])>
            <span class="muted">Cleaning schedule</span>
            @if ($areas->isEmpty())
                <strong>No areas yet</strong>
            @elseif ($overdue > 0)
                <strong>{{ $overdue }} {{ str('area')->plural($overdue) }} overdue</strong>
            @else
                <strong>All {{ $areas->count() }} areas up to date</strong>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($areas->isEmpty())
                <div class="empty-state">
                    <x-icon name="list-checks" :size="28" />
                    <p><strong>No areas on the schedule yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Area</th><th>Every</th><th>Last cleaned</th><th>Due</th>@can('cleaning.log')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($areas as $area)
                                @php $due = $area->dueOn(); @endphp
                                <tr id="area-{{ $area->id }}">
                                    <td class="wide-cell">
                                        <strong>{{ $area->name }}</strong>
                                        @if ($area->building) <span class="muted small">· {{ $area->building->name }}</span> @endif
                                        @if ($area->instructions) <br><small class="muted">{{ $area->instructions }}</small> @endif
                                    </td>
                                    <td class="nowrap">{{ $area->every() }}</td>
                                    <td class="nowrap">
                                        @if ($area->lastClean)
                                            {{ $area->lastClean->cleaned_at->format('j M, H:i') }}
                                            <br><small class="muted">{{ $area->lastClean->user?->name ?? 'Someone' }}</small>
                                        @else
                                            <span class="muted">Never</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        @if ($due === null)
                                            <span class="pill pill-fail">Now</span>
                                        @elseif ($due->lt(today()))
                                            <span class="pill pill-fail" title="Due {{ $due->format('j M') }}">Overdue</span>
                                        @elseif ($due->isToday())
                                            <span class="pill status-waiting">Today</span>
                                        @else
                                            {{ $due->format('D j M') }}
                                        @endif
                                    </td>
                                    @can('cleaning.log')
                                        <td class="nowrap"><div class="row-actions">
                                            <form method="POST" action="{{ route('cleaning.log', $area) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm">Cleaned</button>
                                            </form>
                                            @can('cleaning.edit')
                                                <form method="POST" action="{{ route('cleaning.areas.destroy', $area) }}" data-confirm="Remove {{ $area->name }} and its cleaning history?">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="link-btn danger small">Remove</button>
                                                </form>
                                            @endcan
                                        </div></td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">Recently cleaned</h3>
            @if ($recent->isEmpty())
                <p class="muted">Nothing signed off yet.</p>
            @else
                <div class="card">
                    <ul class="plain-list">
                        @foreach ($recent as $log)
                            <li><strong>{{ $log->cleaned_at->format('D j M, H:i') }}</strong> · {{ $log->area->name }} · {{ $log->user?->name ?? 'Someone' }}@if ($log->note) <span class="muted">· {{ $log->note }}</span>@endif</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        @can('cleaning.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('cleaning.areas.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add an area</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Ground floor toilets" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Building</span>
                        <select name="building_id">
                            <option value="">Not in a building</option>
                            @foreach ($buildings as $building)
                                <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>How often</span>
                        <select name="frequency" required>
                            @foreach (\App\Models\CleaningArea::FREQUENCIES as $value => $frequency)
                                <option value="{{ $value }}" @selected(old('frequency', 'daily') === $value)>{{ $frequency['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>What to do <small class="muted">(optional)</small></span>
                        <textarea name="instructions" rows="3" maxlength="500" placeholder="e.g. Empty bins, wipe surfaces, mop floor">{{ old('instructions') }}</textarea>
                    </label>
                    <button type="submit" class="btn btn-primary">Add area</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
