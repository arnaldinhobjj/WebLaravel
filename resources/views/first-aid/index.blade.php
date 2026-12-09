@extends('layouts.app')

@section('title', 'First aid')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">First aid <x-icon name="health" :size="26" class="title-icon" /></h2>
            <p class="page-sub">First aid given on site, and the monthly check of each kit. Treatment records are health data: only people with the first aid permission can see them.</p>
        </div>
    </div>

    @if (session('reportIncident'))
        @can('incidents.create')
            <p class="notice notice-warning">Someone went to hospital. <a href="{{ route('incidents.create') }}">Report it as an incident</a> so it can be investigated.</p>
        @endcan
    @endif

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Kits</h3>
            @if ($kits->isEmpty())
                <p class="muted">No kits yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Kit</th><th>Last check</th><th>Next due</th>@can('first_aid.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($kits as $kit)
                                @php $due = $kit->nextCheckDue(); $last = $kit->latestCheck; @endphp
                                <tr>
                                    <td><strong>{{ $kit->name }}</strong><br><span class="muted small">{{ $kit->location }}</span></td>
                                    <td>
                                        @if ($last)
                                            {{ $last->checked_at->format('j M Y') }}
                                            @if ($last->fully_stocked)
                                                <span class="pill pill-pass">Stocked</span>
                                            @else
                                                <span class="pill pill-fail">Short</span>
                                            @endif
                                            @if ($last->note) <br><span class="muted small">{{ $last->note }}</span> @endif
                                        @else
                                            <span class="muted">Never</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        @if ($due === null)
                                            <span class="pill pill-fail">Check now</span>
                                        @else
                                            {{ $due->format('j M') }} @if ($due->lt(today())) <span class="pill pill-fail">Overdue</span> @endif
                                        @endif
                                    </td>
                                    @can('first_aid.edit')
                                        <td class="nowrap">
                                            <span class="row-actions">
                                                <details class="action-done">
                                                    <summary class="btn btn-sm btn-primary">Check</summary>
                                                    <form method="POST" action="{{ route('first-aid.kits.check', $kit) }}" class="action-done-form">
                                                        @csrf
                                                        <label class="check"><input type="radio" name="fully_stocked" value="1" checked> Everything there and in date</label>
                                                        <label class="check"><input type="radio" name="fully_stocked" value="0"> Something is missing</label>
                                                        <label class="field">
                                                            <span>Note <small>(what is missing or was restocked)</small></span>
                                                            <input type="text" name="note" maxlength="200" placeholder="e.g. Out of eye wash pods">
                                                        </label>
                                                        <button type="submit" class="btn btn-sm btn-primary">Save check</button>
                                                    </form>
                                                </details>
                                                <form method="POST" action="{{ route('first-aid.kits.destroy', $kit) }}" data-confirm="Remove {{ $kit->name }} and its checks?">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="link-btn danger small">Remove</button>
                                                </form>
                                            </span>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @error('note') <p class="field-error">{{ $message }}</p> @enderror

            <h3 class="sub-title">Treatments</h3>
            @if ($treatments->isEmpty())
                <div class="empty-state">
                    <x-icon name="health" :size="28" />
                    <p><strong>No first aid recorded.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>Who</th><th>Injury and treatment</th><th>Outcome</th>@can('first_aid.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($treatments as $treatment)
                                <tr>
                                    <td class="nowrap">{{ $treatment->occurred_at->format('j M Y, H:i') }}@if ($treatment->location)<br><span class="muted small">{{ $treatment->location }}</span>@endif</td>
                                    <td>{{ $treatment->patient() }}@if ($treatment->user_id === null) <br><span class="muted small">Visitor</span>@endif</td>
                                    <td class="wide-cell">{{ $treatment->injury }}<br><span class="muted small">{{ $treatment->treatment }}@if ($treatment->treatedBy) · {{ $treatment->treatedBy->name }}@endif</span></td>
                                    <td class="nowrap"><span @class(['pill', 'pill-fail' => $treatment->isSerious()])>{{ $treatment->outcomeLabel() }}</span></td>
                                    @can('first_aid.edit')
                                        <td>
                                            <form method="POST" action="{{ route('first-aid.treatments.destroy', $treatment) }}" data-confirm="Remove this record?">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $treatments->links() }}
            @endif
        </div>

        @canany(['first_aid.create', 'first_aid.edit'])
            <aside class="ticket-sidebar">
                @can('first_aid.create')
                    <form method="POST" action="{{ route('first-aid.treatments.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record first aid</h3>
                        <label class="field">
                            <span>When</span>
                            <input type="datetime-local" name="occurred_at" required max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('occurred_at', now()->format('Y-m-d\TH:i')) }}" @error('occurred_at') aria-invalid="true" @enderror>
                            @error('occurred_at') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Who</span>
                                <select name="user_id" @error('user_id') aria-invalid="true" @enderror>
                                    <option value="">A visitor…</option>
                                    @foreach ($people as $person)
                                        <option value="{{ $person->id }}" @selected((int) old('user_id') === $person->id)>{{ $person->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>Visitor’s name</span>
                                <input type="text" name="patient_name" maxlength="120" value="{{ old('patient_name') }}">
                            </label>
                        </div>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                        <label class="field">
                            <span>Where <small>(optional)</small></span>
                            <input type="text" name="location" maxlength="120" value="{{ old('location') }}" placeholder="e.g. Warehouse B, bay 4">
                        </label>
                        <label class="field">
                            <span>Injury or illness</span>
                            <input type="text" name="injury" maxlength="200" required value="{{ old('injury') }}" placeholder="e.g. Cut to left thumb" @error('injury') aria-invalid="true" @enderror>
                            @error('injury') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Treatment</span>
                            <input type="text" name="treatment" maxlength="300" required value="{{ old('treatment') }}" placeholder="e.g. Cleaned and dressed" @error('treatment') aria-invalid="true" @enderror>
                            @error('treatment') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Outcome</span>
                            <select name="outcome" required>
                                @foreach (\App\Models\FirstAidTreatment::OUTCOMES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('outcome', 'work') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="btn btn-primary">Record</button>
                    </form>
                @endcan
                @can('first_aid.edit')
                    <form method="POST" action="{{ route('first-aid.kits.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Add a kit</h3>
                        <label class="field">
                            <span>Name</span>
                            <input type="text" name="name" maxlength="80" required placeholder="e.g. Workshop kit">
                        </label>
                        <label class="field">
                            <span>Where</span>
                            <input type="text" name="location" maxlength="120" required placeholder="e.g. Wall by the workshop door">
                        </label>
                        <button type="submit" class="btn">Add kit</button>
                    </form>
                @endcan
            </aside>
        @endcanany
    </div>
@endsection
