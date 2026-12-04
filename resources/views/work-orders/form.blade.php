@extends('layouts.app')

@section('title', $order->exists ? 'Edit work order #'.$order->id : 'New work order')

@php
    $canAssign = auth()->user()?->can('work_orders.edit') ?? false;
@endphp

@section('content')
    <a href="{{ $order->exists ? route('work-orders.show', $order) : route('work-orders.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $order->exists ? '#'.$order->id.' '.$order->title : 'Work orders' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $order->exists ? 'Edit work order' : 'New work order' }}</h2>
            @if (! $order->exists && ($order->maintenance_task_id || $order->incident_id))
                <p class="page-sub">Filled in from {{ $order->maintenance_task_id ? 'the maintenance task' : 'incident #'.$order->incident_id }}.@if ($order->maintenance_task_id) Finishing the work order logs the task as done.@endif</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $order->exists ? route('work-orders.update', $order) : route('work-orders.store') }}" class="narrow-form">
        @csrf
        @if ($order->exists) @method('PUT') @endif
        @if (! $order->exists)
            <input type="hidden" name="maintenance_task_id" value="{{ old('maintenance_task_id', $order->maintenance_task_id) }}">
            <input type="hidden" name="incident_id" value="{{ old('incident_id', $order->incident_id) }}">
            <input type="hidden" name="equipment_id" value="{{ old('equipment_id', $order->equipment_id) }}">
        @endif
        <div class="card">
            <label class="field">
                <span>What needs doing</span>
                <input type="text" name="title" maxlength="160" required value="{{ old('title', $order->title) }}" placeholder="e.g. Replace the broken door closer" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row">
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', $order->building_id) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Where exactly <small>(optional)</small></span>
                    <input type="text" name="location" maxlength="120" value="{{ old('location', $order->location) }}" placeholder="Room, floor, machine…">
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Priority</span>
                    <select name="priority" required>
                        @foreach (\App\Models\WorkOrder::PRIORITIES as $value => $label)
                            <option value="{{ $value }}" @selected(old('priority', $order->priority) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('priority') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                @if ($canAssign)
                    <label class="field">
                        <span>Assigned to</span>
                        <select name="assignee_id">
                            <option value="">Nobody yet</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('assignee_id', $order->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('assignee_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                @endif
                <label class="field">
                    <span>Due <small>(optional)</small></span>
                    <input type="date" name="due_on" value="{{ old('due_on', $order->due_on?->toDateString()) }}" @unless ($order->exists) min="{{ today()->toDateString() }}" @endunless @error('due_on') aria-invalid="true" @enderror>
                    @error('due_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Details <small>(optional)</small></span>
                <textarea name="description" rows="5" maxlength="10000" placeholder="What is wrong, parts needed, access…">{{ old('description', $order->description) }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @unless ($order->exists)
                <label class="field">
                    <span>Checklist <small>(optional, one step per line)</small></span>
                    <textarea name="checklist" rows="4" placeholder="Isolate the power&#10;Swap the part&#10;Test and sign off">{{ old('checklist') }}</textarea>
                    @error('checklist') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            @endunless
        </div>
        <div class="form-actions">
            <a href="{{ $order->exists ? route('work-orders.show', $order) : route('work-orders.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $order->exists ? 'Save' : 'Raise work order' }}</button>
        </div>
    </form>
@endsection
