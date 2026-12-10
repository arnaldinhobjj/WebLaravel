@extends('layouts.app')

@section('title', 'Safety roles')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Safety roles</h2>
            <p class="page-sub">Who the first aiders, fire marshals and other safety role holders are in each building. Someone counts as cover when their certificate for the role is in date and they aren’t on leave today.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $shortfalls > 0])><span class="muted">Short of cover today</span><strong>{{ $shortfalls }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => $lapsed > 0])><span class="muted">Certificates expired or missing</span><strong>{{ $lapsed }}</strong></div>
        <div class="card stat-card"><span class="muted">Running out in 30 days</span><strong>{{ $expiring }}</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            @forelse ($byBuilding as $rows)
                <h3 class="sub-title">{{ $rows->first()['building']->name }}</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Role</th><th>Cover today</th><th>Who</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td class="nowrap">{{ $row['role']->name }}</td>
                                    <td class="nowrap">
                                        @if ($row['needed'] === 0)
                                            <span class="muted">{{ $row['available'] }} · none set</span>
                                        @elseif ($row['short'])
                                            <span class="pill pill-fail">{{ $row['available'] }} of {{ $row['needed'] }} · short</span>
                                        @else
                                            <span class="pill pill-pass">{{ $row['available'] }} of {{ $row['needed'] }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <ul class="plain-list">
                                            @forelse ($row['holders'] as $entry)
                                                <li>
                                                    {{ $entry['holder']->user->name }}
                                                    @switch($entry['qualification'])
                                                        @case('untrained') <span class="due-badge is-overdue">No {{ $row['role']->course?->name }} certificate</span> @break
                                                        @case('expired') <span class="due-badge is-overdue">Certificate expired {{ $entry['expires_on']->format('j M Y') }}</span> @break
                                                        @case('expiring') <span class="due-badge">Certificate runs out {{ $entry['expires_on']->format('j M Y') }}</span> @break
                                                    @endswitch
                                                    @if ($entry['away']) <span class="pill status-closed">On leave today</span> @endif
                                                    @can('safety_roles.edit')
                                                        <form method="POST" action="{{ route('safety-roles.holders.destroy', $entry['holder']) }}" class="inline-form" data-confirm="Take {{ $entry['holder']->user->name }} off as {{ $row['role']->name }} for {{ $row['building']->name }}?">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="link-btn">Remove</button>
                                                        </form>
                                                    @endcan
                                                </li>
                                            @empty
                                                <li class="muted">Nobody named</li>
                                            @endforelse
                                        </ul>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @empty
                <div class="empty-state"><p><strong>{{ $roles->isEmpty() ? 'No safety roles set up yet.' : 'Nobody named for any role yet.' }}</strong></p></div>
            @endforelse
        </div>
        @can('safety_roles.edit')
            <aside class="ticket-sidebar">
                @if ($roles->isNotEmpty())
                    <form method="POST" action="{{ route('safety-roles.holders.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">Name a role holder</h3>
                        <label class="field">
                            <span>Role</span>
                            <select name="safety_role_id" required>
                                @foreach ($roles as $role)
                                    <option value="{{ $role->id }}" @selected((string) old('safety_role_id') === (string) $role->id)>{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Person</span>
                            <select name="user_id" required @error('user_id', 'holder') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            @error('user_id', 'holder') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Building</span>
                            <select name="building_id" required @error('building_id', 'holder') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($buildings as $building)
                                    <option value="{{ $building->id }}" @selected((string) old('building_id') === (string) $building->id)>{{ $building->name }}</option>
                                @endforeach
                            </select>
                            @error('building_id', 'holder') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Add</button>
                    </form>
                    <form method="POST" action="{{ route('safety-roles.targets.store') }}" class="card">
                        @csrf
                        <h3 class="sub-title">How many a building needs</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Role</span>
                                <select name="safety_role_id" required>
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->id }}">{{ $role->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>Needed</span>
                                <input type="number" name="needed" min="0" max="50" required value="1">
                            </label>
                        </div>
                        <label class="field">
                            <span>Building</span>
                            <select name="building_id" required>
                                @foreach ($buildings as $building)
                                    <option value="{{ $building->id }}">{{ $building->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="btn">Save</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('safety-roles.roles.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a role</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="60" required value="{{ old('name') }}" placeholder="e.g. Mental health first aider" @error('name', 'role') aria-invalid="true" @enderror>
                        @error('name', 'role') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Needs a certificate in</span>
                        <select name="training_course_id">
                            <option value="">No certificate needed</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course->id }}">{{ $course->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add role</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
