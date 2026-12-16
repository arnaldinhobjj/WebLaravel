@extends('layouts.app')

@section('title', $person->exists ? $person->name : 'Add person')

@section('content')
    <a href="{{ route('tags.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Tags</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $person->exists ? $person->name : 'Add person' }}</h2>
            @if ($person->exists)
                <p class="page-sub">Can, including the Everyone tag: {{ collect(\App\Support\PagePermissions::summary($person->permissions()))->map(fn ($abilities, $page) => $page.': '.implode(', ', $abilities))->join(' · ') ?: 'nothing beyond their home screen and settings' }}.</p>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ $person->exists ? route('people.update', $person) : route('people.store') }}" class="narrow-form">
        @csrf
        @if ($person->exists) @method('PUT') @endif

        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" value="{{ old('name', $person->name) }}" required maxlength="80" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Job title</span>
                    <input type="text" name="job_title" value="{{ old('job_title', $person->job_title) }}" maxlength="80">
                    @error('job_title') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Email (used to sign in)</span>
                    <input type="email" name="email" value="{{ old('email', $person->email) }}" required maxlength="255" @error('email') aria-invalid="true" @enderror>
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>{{ $person->exists ? 'New password (leave empty to keep it)' : 'Password (leave empty to email them an invite)' }}</span>
                    <input type="password" name="password" minlength="8" autocomplete="new-password" @error('password') aria-invalid="true" @enderror>
                    @error('password') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Department</span>
                    <select name="department_id">
                        <option value="">No department</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((int) old('department_id', $person->department_id) === $department->id)>
                                {{ $department->name }}@if ($department->tags->isNotEmpty()) ({{ $department->tags->pluck('name')->join(', ') }})@endif
                            </option>
                        @endforeach
                    </select>
                    @error('department_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Reports to</span>
                    <select name="manager_id" @error('manager_id') aria-invalid="true" @enderror>
                        <option value="">Nobody</option>
                        @foreach ($managers as $manager)
                            <option value="{{ $manager->id }}" @selected((string) old('manager_id', $person->manager_id) === (string) $manager->id)>{{ $manager->name }}</option>
                        @endforeach
                    </select>
                    @error('manager_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Started on <small class="muted">(for probation and anniversaries)</small></span>
                    <input type="date" name="started_on" value="{{ old('started_on', $person->started_on?->toDateString()) }}" @error('started_on') aria-invalid="true" @enderror>
                    @error('started_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>

            <fieldset class="check-list">
                <legend>Extra tags, on top of their department’s</legend>
                @php $selected = array_map('intval', old('tags', $person->exists ? $person->tags->modelKeys() : [])); @endphp
                @forelse ($tags as $tag)
                    <label class="check">
                        <input type="checkbox" name="tags[]" value="{{ $tag->id }}" @checked(in_array($tag->id, $selected, true))>
                        <span>{{ $tag->name }}<small>{{ collect(\App\Support\PagePermissions::summary($tag->permissions ?? []))->map(fn ($abilities, $page) => $page.': '.implode(', ', $abilities))->join(' · ') ?: 'Grants nothing yet' }}</small></span>
                    </label>
                @empty
                    <p class="muted">No tags yet.</p>
                @endforelse
                @error('tags') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
        </div>

        <div class="form-actions">
            <a href="{{ route('tags.index') }}" class="btn">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $person->exists ? 'Save' : 'Add person' }}</button>
        </div>
    </form>

    @if ($person->exists)
        <section class="card narrow-form" aria-labelledby="account-title">
            <h3 id="account-title" class="sub-title">Account</h3>
            @if ($person->isActive())
                <p>Active. Last signed in: {{ $person->last_login_at?->format('j M Y, H:i') ?? 'never' }}.</p>
                @unless ($person->is(auth()->user()))
                    <form method="POST" action="{{ route('people.deactivate', $person) }}" data-confirm="Deactivate {{ $person->name }}’s account? They won’t be able to sign in, and their AI tokens and calendar link stop working. You can turn it back on later.">
                        @csrf
                        <button type="submit" class="btn btn-ghost-danger">Deactivate account</button>
                    </form>
                    <p class="muted small">For leavers. Everything they did stays under their name.</p>
                @endunless
            @else
                <p><span class="pill">Deactivated</span> since {{ $person->deactivated_at->format('j M Y') }}. They can’t sign in.</p>
                <form method="POST" action="{{ route('people.reactivate', $person) }}">
                    @csrf
                    <button type="submit" class="btn">Reactivate account</button>
                </form>
            @endif
            @if ($person->isActive() && $person->last_login_at === null)
                <form method="POST" action="{{ route('people.invite', $person) }}">
                    @csrf
                    <button type="submit" class="btn">Send invite email</button>
                </form>
                <p class="muted small">They haven’t signed in yet. The invite lets them choose their own password; it works for a week.</p>
            @endif
            @if ($person->hasTwoFactor())
                <p>Two-step sign-in is on.</p>
                <form method="POST" action="{{ route('people.two-factor.reset', $person) }}" data-confirm="Turn off two-step sign-in for {{ $person->name }}? Only do this if they lost their phone and recovery codes. They’ll sign in with their password alone until they set it up again.">
                    @csrf
                    <button type="submit" class="btn">Turn off two-step sign-in</button>
                </form>
            @endif
            @error('account') <p class="field-error">{{ $message }}</p> @enderror
        </section>
    @endif
@endsection
