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
