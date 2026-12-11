@extends('layouts.app')

@section('title', 'One-to-ones: '.$person->name)

@section('content')
    <a href="{{ route('appraisals.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> One-to-ones</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $isMe ? 'Your one-to-ones and appraisals' : 'One-to-ones: '.$person->name }}</h2>
            <p class="page-sub">@include('appraisals._status')</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <dl class="facts card">
                <div><dt>Reports to</dt><dd>{{ $person->manager?->name ?? 'Nobody set' }}</dd></div>
                @if ($person->started_on) <div><dt>Started</dt><dd>{{ $person->started_on->format('j M Y') }}</dd></div> @endif
                <div><dt>Last one-to-one</dt><dd>@include('appraisals._one_to_one')</dd></div>
            </dl>

            <h3 class="sub-title">Meetings</h3>
            @forelse ($meetings as $meeting)
                <article class="card">
                    <p><strong>{{ \App\Models\OneToOne::KINDS[$meeting->kind] ?? $meeting->kind }}</strong> · {{ $meeting->held_on->format('j M Y') }} · {{ $meeting->manager?->name }}
                        @if ($meeting->rating) · <span class="pill">{{ \App\Models\OneToOne::RATINGS[$meeting->rating] ?? $meeting->rating }}</span> @endif
                    </p>
                    <div class="prose">{!! nl2br(e($meeting->manager_notes)) !!}</div>
                    @if ($meeting->next_on) <p class="muted small">Next one-to-one {{ $meeting->next_on->format('j M Y') }}</p> @endif

                    @if ($isMe)
                        <form method="POST" action="{{ route('appraisals.notes.update', $meeting) }}">
                            @csrf
                            @method('PATCH')
                            <label class="field">
                                <span>Your notes <small class="muted">(your manager and HR can see these)</small></span>
                                <textarea name="report_notes" rows="3" maxlength="5000">{{ $errors->hasBag('notes'.$meeting->id) ? old('report_notes') : $meeting->report_notes }}</textarea>
                                @error('report_notes', 'notes'.$meeting->id) <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <button type="submit" class="btn btn-sm">Save your notes</button>
                        </form>
                    @elseif ($meeting->report_notes)
                        <h4 class="muted small">{{ $person->name }}’s notes · {{ $meeting->report_notes_at?->format('j M Y') }}</h4>
                        <div class="prose">{!! nl2br(e($meeting->report_notes)) !!}</div>
                    @endif
                </article>
            @empty
                <p class="muted">No one-to-ones or appraisals written up yet.</p>
            @endforelse
        </div>
        @if ($mayRecord)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('appraisals.store', $person) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Write up a meeting</h3>
                    <label class="field">
                        <span>Kind</span>
                        <select name="kind">
                            @foreach (\App\Models\OneToOne::KINDS as $value => $label)
                                <option value="{{ $value }}" @selected(old('kind', 'one_to_one') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Held on</span>
                        <input type="date" name="held_on" required max="{{ today()->toDateString() }}" value="{{ old('held_on', today()->toDateString()) }}" @error('held_on', 'meeting') aria-invalid="true" @enderror>
                        @error('held_on', 'meeting') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Rating <small class="muted">(appraisals only)</small></span>
                        <select name="rating" @error('rating', 'meeting') aria-invalid="true" @enderror>
                            <option value="">—</option>
                            @foreach (\App\Models\OneToOne::RATINGS as $value => $label)
                                <option value="{{ $value }}" @selected(old('rating') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('rating', 'meeting') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What you talked about and agreed</span>
                        <textarea name="manager_notes" rows="6" maxlength="5000" required @error('manager_notes', 'meeting') aria-invalid="true" @enderror>{{ old('manager_notes') }}</textarea>
                        @error('manager_notes', 'meeting') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Next one-to-one <small class="muted">(optional)</small></span>
                        <input type="date" name="next_on" value="{{ old('next_on', today()->addWeeks(\App\Models\OneToOne::NEXT_WEEKS)->toDateString()) }}" @error('next_on', 'meeting') aria-invalid="true" @enderror>
                        @error('next_on', 'meeting') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Save</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
