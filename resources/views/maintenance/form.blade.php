@extends('layouts.app')

@section('title', $task->exists ? 'Edit '.$task->name : 'New maintenance task')

@section('content')
    <a href="{{ $task->exists ? route('maintenance.show', $task) : route('maintenance.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $task->exists ? $task->name : 'Maintenance' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $task->exists ? 'Edit task' : 'New maintenance task' }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $task->exists ? route('maintenance.update', $task) : route('maintenance.store') }}" class="narrow-form">
        @csrf
        @if ($task->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Task</span>
                    <input type="text" name="name" maxlength="160" required value="{{ old('name', $task->name) }}" placeholder="e.g. Test the fire alarm" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Building <small>(optional)</small></span>
                    <select name="building_id">
                        <option value="">None</option>
                        @foreach ($buildings as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('building_id', $task->building_id ?? request('building')) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('building_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Asset or place <small>(optional)</small></span>
                    <input type="text" name="asset" maxlength="120" value="{{ old('asset', $task->asset) }}" placeholder="e.g. Building C, generator 2" @error('asset') aria-invalid="true" @enderror>
                    @error('asset') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Equipment <small>(optional)</small></span>
                    <select name="equipment_id">
                        <option value="">None</option>
                        @foreach ($equipment as $choice)
                            <option value="{{ $choice->id }}" @selected((string) old('equipment_id', $task->equipment_id) === (string) $choice->id)>{{ $choice->label() }}</option>
                        @endforeach
                    </select>
                    @error('equipment_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Every (days)</span>
                    <input type="number" name="every_days" min="1" max="1825" required value="{{ old('every_days', $task->every_days) }}" list="maintenance-intervals" @error('every_days') aria-invalid="true" @enderror>
                    <datalist id="maintenance-intervals">
                        @foreach (\App\Models\MaintenanceTask::INTERVALS as $days => $label)
                            <option value="{{ $days }}">{{ $label }}</option>
                        @endforeach
                    </datalist>
                    @error('every_days') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Next due</span>
                    <input type="date" name="next_due_on" required value="{{ old('next_due_on', $task->next_due_on?->toDateString()) }}" @error('next_due_on') aria-invalid="true" @enderror>
                    @error('next_due_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Assigned to <small>(can mark it done)</small></span>
                    <select name="assignee_id">
                        <option value="">Nobody</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('assignee_id', $task->assignee_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('assignee_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>Instructions <small>(optional)</small></span>
                <textarea name="instructions" rows="6" maxlength="5000" placeholder="Steps, readings to take, where the keys are…">{{ old('instructions', $task->instructions) }}</textarea>
                @error('instructions') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <div class="form-actions">
            <a href="{{ $task->exists ? route('maintenance.show', $task) : route('maintenance.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $task->exists ? 'Save' : 'Add task' }}</button>
        </div>
    </form>
@endsection
