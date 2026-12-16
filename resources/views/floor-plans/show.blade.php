@extends('layouts.app')

@section('title', $plan->name)

@section('content')
    <a href="{{ route('floor-plans.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Floor plans</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $plan->name }}</h2>
            <p class="page-sub">{{ $plan->building?->name ? $plan->building->name.' · ' : '' }}{{ $day->format('l j F') }}. Green desks are free: pick one to book it.</p>
        </div>
        <div class="page-head-actions">
            @can('desks.edit')
                @if ($editing)
                    <a href="{{ route('floor-plans.show', ['floorPlan' => $plan, 'date' => $day->toDateString()]) }}" class="btn">Done pinning</a>
                @else
                    <a href="{{ route('floor-plans.show', ['floorPlan' => $plan, 'edit' => 1]) }}" class="btn">Pin desks and rooms</a>
                @endif
            @endcan
        </div>
    </div>

    @unless ($editing)
        <nav class="tabs desk-days" aria-label="Day">
            @foreach ($days as $option)
                <a href="{{ route('floor-plans.show', ['floorPlan' => $plan, 'date' => $option->toDateString()]) }}" @class(['tab', 'is-active' => $option->isSameDay($day)]) @if ($option->isSameDay($day)) aria-current="page" @endif>{{ $option->isToday() ? 'Today' : $option->format('D j') }}</a>
            @endforeach
        </nav>
    @endunless
    @error('date') <p class="notice notice-warning">{{ $message }}</p> @enderror

    @if ($editing)
        <form method="POST" action="{{ route('floor-plans.place', $plan) }}" class="card filters" data-floor-plan-pin>
            @csrf
            <label class="field-inline">
                <span>Pin</span>
                <select name="place" required>
                    <optgroup label="Desks">
                        @foreach ($unplacedDesks as $desk)
                            <option value="desk-{{ $desk->id }}">{{ $desk->code }}{{ $desk->floor_plan_id ? ' (moves it)' : '' }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="Rooms">
                        @foreach ($unplacedRooms as $room)
                            <option value="room-{{ $room->id }}">{{ $room->name }}{{ $room->floor_plan_id ? ' (moves it)' : '' }}</option>
                        @endforeach
                    </optgroup>
                </select>
            </label>
            <input type="hidden" name="x">
            <input type="hidden" name="y">
            <span class="muted small">then click where it is on the plan.</span>
        </form>
    @endif

    <div class="card floor-plan-card">
        @if ($image)
            <div class="floor-plan" @if ($editing) data-floor-plan-canvas @endif>
                <img src="{{ route('files.raw', $image) }}" alt="Plan of {{ $plan->name }}">
                @foreach ($desks as $desk)
                    @continue($desk->map_x === null)
                    @php
                        $booking = $deskBookings->get($desk->id);
                        $state = $desk->out_of_use ? 'off' : ($booking ? ($booking->user_id === $me->id ? 'mine' : 'taken') : 'free');
                        $label = "Desk {$desk->code}: ".match ($state) { 'off' => 'out of use', 'mine' => 'booked by you', 'taken' => 'booked by '.$booking->user->name, default => 'free' };
                    @endphp
                    @if ($state === 'free' && ! $editing && $me->can('desks.book'))
                        <form method="POST" action="{{ route('desks.book', $desk) }}" class="floor-pin is-free" style="left: {{ $desk->map_x }}%; top: {{ $desk->map_y }}%">
                            @csrf
                            <input type="hidden" name="date" value="{{ $day->toDateString() }}">
                            <input type="hidden" name="floor_plan" value="{{ $plan->id }}">
                            <button type="submit" title="{{ $label }}. Book it" aria-label="{{ $label }}. Book it">{{ $desk->code }}</button>
                        </form>
                    @else
                        <span class="floor-pin is-{{ $state }}" style="left: {{ $desk->map_x }}%; top: {{ $desk->map_y }}%" title="{{ $label }}" role="img" aria-label="{{ $label }}">{{ $desk->code }}</span>
                    @endif
                @endforeach
                @foreach ($rooms as $room)
                    @continue($room->map_x === null)
                    @php $count = $roomBookings->get($room->id)?->count() ?? 0; @endphp
                    <a href="{{ route('rooms.book', ['room' => $room->id, 'date' => $day->toDateString()]) }}" class="floor-pin is-room" style="left: {{ $room->map_x }}%; top: {{ $room->map_y }}%" title="{{ $room->name }}: {{ $count }} {{ Str::plural('booking', $count) }} that day">{{ $room->name }}</a>
                @endforeach
            </div>
        @else
            <p class="muted">This plan has no picture yet.</p>
        @endif
        <p class="floor-legend muted small"><span class="floor-pin is-free">Free</span> <span class="floor-pin is-mine">Yours</span> <span class="floor-pin is-taken">Booked</span> <span class="floor-pin is-off">Out of use</span> <span class="floor-pin is-room">Room</span></p>
    </div>

    @if ($editing && ($desks->isNotEmpty() || $rooms->isNotEmpty()))
        <h3 class="sub-title">On this plan</h3>
        <ul class="card plain-list">
            @foreach ($desks->concat($rooms) as $item)
                @php $key = ($item instanceof \App\Models\Desk ? 'desk-' : 'room-').$item->id; @endphp
                <li>
                    {{ $item instanceof \App\Models\Desk ? 'Desk '.$item->code : $item->name }}
                    <form method="POST" action="{{ route('floor-plans.place', $plan) }}" class="inline-form">
                        @csrf
                        <input type="hidden" name="place" value="{{ $key }}">
                        <input type="hidden" name="remove" value="1">
                        <button type="submit" class="link-btn danger">Take off the plan</button>
                    </form>
                </li>
            @endforeach
        </ul>
        <form method="POST" action="{{ route('floor-plans.destroy', $plan) }}" data-confirm="Remove this floor plan? Desks and rooms stay bookable from their lists.">
            @csrf
            @method('DELETE')
            <button type="submit" class="link-btn danger">Remove this floor plan</button>
        </form>
    @endif
@endsection
