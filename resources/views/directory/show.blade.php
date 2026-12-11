@extends('layouts.app')

@section('title', $person->name)

@section('content')
    <p><a href="{{ route('directory.index') }}" class="back-link"><x-icon name="arrow-left" :size="14" /> Directory</a></p>

    <div class="card directory-profile">
        <span class="avatar-initials avatar-xl" aria-hidden="true">{{ $person->initials() }}</span>
        <div>
            <h2 class="section-title">{{ $person->name }}</h2>
            <p class="page-sub">{{ $person->job_title ?: 'No job title' }}</p>
            <dl class="profile-facts">
                <dt>Department</dt>
                <dd>
                    @if ($person->department)
                        <a href="{{ route('directory.index', ['department' => $person->department_id]) }}">{{ $person->department->name }}</a>
                    @else
                        <span class="muted">None</span>
                    @endif
                </dd>
                @if ($person->manager)
                    <dt>Reports to</dt>
                    <dd><a href="{{ route('directory.show', $person->manager) }}">{{ $person->manager->name }}</a> · <a href="{{ route('directory.org-chart', ['person' => $person->username]) }}" class="small">Org chart</a></dd>
                @endif
                <dt>Email</dt>
                <dd><a href="mailto:{{ $person->email }}">{{ $person->email }}</a></dd>
                @if ($shift)
                    <dt>Shift</dt>
                    <dd>
                        @if ($shift->isNow())
                            <span class="pill status-resolved"><span class="pill-dot"></span> On shift now</span> until {{ $shift->ends_at->format('H:i') }}
                        @else
                            Next: {{ $shift->starts_at->isToday() ? 'today' : ($shift->starts_at->isTomorrow() ? 'tomorrow' : $shift->starts_at->format('D j M')) }}, {{ $shift->timeRange() }}
                        @endif
                        @if ($shift->position) <span class="muted">· {{ $shift->position }}</span> @endif
                    </dd>
                @endif
                @if ($teams->isNotEmpty())
                    <dt>Teams</dt>
                    <dd>
                        @foreach ($teams as $team)
                            <a href="{{ route('teams.show', $team) }}">{{ $team->name }}</a>@if (! $loop->last), @endif
                        @endforeach
                    </dd>
                @endif
                <dt>Username</dt>
                <dd><code>{{ '@'.$person->username }}</code> <span class="muted small">mention them on a ticket with this</span></dd>
            </dl>
            <div class="page-head-actions">
                @can('emails.send')
                    <a href="{{ route('emails.create', ['to' => $person->id]) }}" class="btn btn-primary"><x-icon name="message" :size="16" /> Write an email</a>
                @endcan
                @can('tickets.view_all')
                    <a href="{{ route('tickets.index', ['assignee' => $person->id]) }}" class="btn"><x-icon name="ticket" :size="16" /> Their tickets</a>
                @endcan
                @can('people.edit')
                    <a href="{{ route('people.edit', $person) }}" class="btn">Edit</a>
                @endcan
            </div>
        </div>
    </div>

    @if ($emergencyContacts !== null)
        <h3 class="sub-title" id="emergency-contacts">Emergency contacts</h3>
        @if ($emergencyContacts->isEmpty())
            <p class="muted">{{ $me->is($person) ? 'You haven’t given any yet.' : 'None given.' }} @if ($me->is($person)) <a href="{{ route('emergency-contacts.edit') }}">Add them</a> @endif</p>
        @else
            <div class="card">
                <ul class="plain-list">
                    @foreach ($emergencyContacts as $contact)
                        <li><strong>{{ $contact->name }}</strong> <span class="muted">({{ $contact->relationship }})</span> · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->phone) }}">{{ $contact->phone }}</a>@if ($contact->alt_phone) · <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->alt_phone) }}">{{ $contact->alt_phone }}</a>@endif</li>
                    @endforeach
                </ul>
            </div>
            @if ($me->is($person)) <p class="small"><a href="{{ route('emergency-contacts.edit') }}">Change your emergency contacts</a></p> @endif
        @endif
    @endif

    @if ($credentials !== null && ($credentials->isNotEmpty() || $me->can('access.create')))
        <h3 class="sub-title" id="access">Badges and keys</h3>
        @if ($credentials->isEmpty())
            <p class="muted">None issued.</p>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Number</th><th>Opens</th><th>Issued</th><th>State</th></tr></thead>
                    <tbody>
                        @foreach ($credentials as $credential)
                            <tr>
                                <td class="nowrap"><strong>{{ $credential->number }}</strong> <span class="muted small">{{ \App\Models\AccessCredential::KINDS[$credential->kind] }}</span></td>
                                <td>{{ $credential->areasLabel() }}</td>
                                <td class="nowrap">{{ $credential->issued_on->format('j M Y') }}</td>
                                <td>@include('access._state')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @can('access.create')
            <p><a href="{{ route('access.create', ['user' => $person->id]) }}" class="btn btn-sm"><x-icon name="key" :size="14" /> Issue a badge or key</a></p>
        @endcan
    @endif

    @if ($checks !== [])
        <h3 class="sub-title" id="checks">Checks</h3>
        <div class="card table-scroll">
            <table class="access-table person-checks">
                <thead><tr><th>Check</th><th>Where it stands</th></tr></thead>
                <tbody>
                    @foreach ($checks as $check)
                        <tr>
                            <td>@if ($check['url'])<a href="{{ $check['url'] }}">{{ $check['label'] }}</a>@else{{ $check['label'] }}@endif</td>
                            <td><span @class(['due-badge', 'is-overdue' => $check['state'] === 'bad', 'is-due-today' => $check['state'] === 'warn', 'is-ok' => $check['state'] === 'ok'])>{{ $check['detail'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($training !== null)
        <h3 class="sub-title" id="training">Training</h3>
        @if ($training->isEmpty())
            <p class="muted">No training recorded.</p>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Course</th><th>Completed</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach ($training as $record)
                            <tr>
                                <td>{{ $record->course->name }}</td>
                                <td>{{ $record->completed_on->format('j M Y') }}</td>
                                <td>@include('training._cell')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($trainingHistory->count() > $training->count() || $me->can('training.delete'))
                <details class="training-history">
                    <summary class="link-btn">All records ({{ $trainingHistory->count() }})</summary>
                    <ul class="time-entries">
                        @foreach ($trainingHistory as $record)
                            <li>
                                <strong>{{ $record->course->name }}</strong>
                                <span>{{ $record->completed_on->format('j M Y') }}{{ $record->note ? ' · '.$record->note : '' }}</span>
                                @can('training.delete')
                                    <form method="POST" action="{{ route('training.records.destroy', $record) }}" data-confirm="Remove this training record?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-btn danger small">Remove</button>
                                    </form>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endif
    @endif

    @if ($colleagues->isNotEmpty())
        <h3 class="sub-title">Also in {{ $person->department->name }}</h3>
        <ul class="directory-grid">
            @foreach ($colleagues as $colleague)
                <li class="card directory-card">
                    <span class="avatar-initials avatar-lg" aria-hidden="true">{{ $colleague->initials() }}</span>
                    <div class="directory-card-body">
                        <a href="{{ route('directory.show', $colleague) }}" class="directory-name">{{ $colleague->name }}</a>
                        <span class="muted">{{ $colleague->job_title ?: 'No job title' }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
