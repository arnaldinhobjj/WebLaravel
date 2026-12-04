@extends('layouts.app')

@section('title', $team->name)

@section('content')
    <a href="{{ route('teams.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Teams</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $team->name }}</h2>
            <p class="page-sub">
                {{ $team->description ? $team->description.' · ' : '' }}Lead: {{ $team->lead?->name ?? 'nobody' }} · {{ $team->members->count() }} {{ str('member')->plural($team->members->count()) }}
                @if ($latest !== null && $gaps > 0) · <strong class="text-danger">{{ $gaps }} training {{ str('gap')->plural($gaps) }}</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            @can('emails.send')
                @if ($team->members->isNotEmpty())
                    <a href="{{ route('emails.create', ['to' => $team->members->pluck('id')->implode(',')]) }}" class="btn"><x-icon name="at" :size="16" /> Email the team</a>
                @endif
            @endcan
            @if ($canManage)
                <a href="{{ route('teams.edit', $team) }}" class="btn">{{ $me->can('teams.edit') ? 'Edit' : 'Change members' }}</a>
            @endif
        </div>
    </div>

    @if ($team->members->isEmpty())
        <p class="muted">Nobody in this team yet.</p>
    @else
        <div class="card table-scroll">
            <table class="access-table rota training-matrix">
                <thead>
                    <tr>
                        <th>Member</th>
                        @if ($onShift !== null) <th>Now</th> @endif
                        @if ($latest !== null)
                            @foreach ($team->requiredCourses as $course)
                                <th>{{ $course->name }}</th>
                            @endforeach
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($team->members as $member)
                        <tr>
                            <th scope="row">
                                @can('directory.view')<a href="{{ route('directory.show', $member) }}">{{ $member->name }}</a>@else{{ $member->name }}@endcan
                                @if ($member->id === $team->lead_id) <span class="pill">Lead</span> @endif
                                <br><span class="muted small">{{ collect([$member->job_title, $member->department?->name])->filter()->implode(' · ') }}</span>
                            </th>
                            @if ($onShift !== null)
                                <td>
                                    @if ($shift = $onShift->get($member->id))
                                        <span class="pill status-resolved"><span class="pill-dot"></span> On shift</span> <span class="muted small">until {{ $shift->ends_at->format('H:i') }}</span>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            @endif
                            @if ($latest !== null)
                                @foreach ($team->requiredCourses as $course)
                                    <td>
                                        @php $record = $latest->get("{$member->id}-{$course->id}"); @endphp
                                        @if ($record === null)
                                            <span class="pill pill-fail training-pill">Missing</span>
                                        @else
                                            @include('training._cell')
                                        @endif
                                    </td>
                                @endforeach
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($latest !== null && $team->requiredCourses->isEmpty())
            <p class="muted small">This team doesn’t require any training.</p>
        @endif
    @endif

    @can('teams.delete')
        <form method="POST" action="{{ route('teams.destroy', $team) }}" data-confirm="Delete the team {{ $team->name }}? Its members keep their accounts.">
            @csrf
            @method('DELETE')
            <p><button type="submit" class="link-btn danger">Delete this team</button></p>
        </form>
    @endcan
@endsection
