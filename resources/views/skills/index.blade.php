@extends('layouts.app')

@section('title', 'Skills matrix')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Skills matrix</h2>
            <p class="page-sub">Who can do what: 1 learning, 2 with help, 3 on their own, 4 can teach others. A skill fewer than {{ \App\Models\Skill::MIN_COVER }} people can do on their own is flagged.</p>
        </div>
    </div>

    @php
        $short = $skills->filter(fn ($skill) => $cover[$skill->id] < \App\Models\Skill::MIN_COVER);
    @endphp
    @if ($skills->isNotEmpty())
        <div class="fire-status">
            <div class="card stat-card"><span class="muted">Skills</span><strong>{{ $skills->count() }}</strong></div>
            <div @class(['card', 'stat-card', 'is-bad' => $short->isNotEmpty()])>
                <span class="muted">Fewer than {{ \App\Models\Skill::MIN_COVER }} can do on their own</span>
                <strong>{{ $short->isEmpty() ? 'None' : $short->pluck('name')->implode(', ') }}</strong>
            </div>
        </div>
    @endif

    <form method="GET" action="{{ route('skills.index') }}" class="filters" data-auto-submit>
        <label class="field-inline">
            <span>Department</span>
            <select name="department">
                <option value="">All</option>
                @foreach ($departments as $choice)
                    <option value="{{ $choice->id }}" @selected($department === (string) $choice->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        @if ($categories->isNotEmpty())
            <label class="field-inline">
                <span>Category</span>
                <select name="category">
                    <option value="">All</option>
                    @foreach ($categories as $name)
                        <option value="{{ $name }}" @selected($category === $name)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <noscript><button type="submit" class="btn">Filter</button></noscript>
    </form>

    @if ($mayEdit)
        <details class="card visitor-register" @if ($errors->hasBag('skill') || $skills->isEmpty()) open @endif>
            <summary><x-icon name="settings" :size="16" /> Skills ({{ $skills->count() }})</summary>
            <div class="visitor-form">
                @foreach ($skills as $skill)
                    <form method="POST" action="{{ route('skills.update', $skill) }}" class="course-row">
                        @csrf
                        @method('PUT')
                        <label class="sr-only" for="skill-name-{{ $skill->id }}">Name</label>
                        <input id="skill-name-{{ $skill->id }}" type="text" name="name" maxlength="80" required value="{{ $skill->name }}">
                        <label class="sr-only" for="skill-category-{{ $skill->id }}">Category</label>
                        <input id="skill-category-{{ $skill->id }}" type="text" name="category" maxlength="60" value="{{ $skill->category }}" placeholder="Category">
                        <button type="submit" class="btn btn-sm">Save</button>
                        <button type="submit" class="link-btn danger small" form="delete-skill-{{ $skill->id }}">Delete</button>
                    </form>
                    <form method="POST" action="{{ route('skills.destroy', $skill) }}" id="delete-skill-{{ $skill->id }}" data-confirm="Delete {{ $skill->name }} and everyone’s ratings for it?" hidden>
                        @csrf
                        @method('DELETE')
                    </form>
                @endforeach
                <form method="POST" action="{{ route('skills.store') }}" class="course-row course-new">
                    @csrf
                    <label class="sr-only" for="skill-name-new">New skill</label>
                    <input id="skill-name-new" type="text" name="name" maxlength="80" required placeholder="New skill, e.g. Reach truck" value="{{ $errors->hasBag('skill') ? old('name') : '' }}">
                    <label class="sr-only" for="skill-category-new">Category</label>
                    <input id="skill-category-new" type="text" name="category" maxlength="60" placeholder="Category, e.g. Warehouse" value="{{ $errors->hasBag('skill') ? old('category') : '' }}">
                    <button type="submit" class="btn btn-sm btn-primary">Add</button>
                </form>
                @error('name', 'skill') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </details>
    @endif

    @if ($skills->isEmpty())
        <div class="empty-state"><p><strong>No skills yet.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table rota training-matrix">
                <thead>
                    <tr>
                        <th>Person</th>
                        @foreach ($skills as $skill)
                            <th>
                                {{ $skill->name }}
                                @if ($skill->category) <br><span class="muted small">{{ $skill->category }}</span> @endif
                                <br><span @class(['small', 'muted' => $cover[$skill->id] >= \App\Models\Skill::MIN_COVER, 'due-badge is-overdue' => $cover[$skill->id] < \App\Models\Skill::MIN_COVER])>{{ $cover[$skill->id] }} on their own</span>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($people as $person)
                        <tr>
                            <th scope="row">
                                <a href="{{ route('skills.person', $person) }}">{{ $person->name }}</a>
                                @if ($person->department) <br><span class="muted small">{{ $person->department->name }}</span> @endif
                            </th>
                            @foreach ($skills as $skill)
                                @php $rating = $ratings["{$person->id}-{$skill->id}"] ?? null; @endphp
                                <td>
                                    @if ($rating)
                                        <span @class(['pill', 'pill-pass' => $rating->level >= \App\Models\Skill::COVER_LEVEL]) title="{{ \App\Models\Skill::LEVELS[$rating->level] }}">{{ $rating->level }}</span>
                                    @else
                                        <span class="muted">–</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $people->links() }}
    @endif
@endsection
