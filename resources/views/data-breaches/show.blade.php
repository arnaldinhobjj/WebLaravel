@extends('layouts.app')

@section('title', $breach->reference())

@section('content')
    <a href="{{ route('data-breaches.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Data breaches</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $breach->reference() }}: {{ $breach->title }}</h2>
            <p class="page-sub">
                <span @class(['pill', 'status-waiting' => $breach->isOpen(), 'status-closed' => ! $breach->isOpen()])>{{ $breach->isOpen() ? 'Open' : 'Closed' }}</span>
                @if ($breach->isOpen() && $breach->reported_at === null && $breach->mayNeedReporting())
                    <span @class(['due-badge', 'is-overdue' => $breach->isReportOverdue()])>{{ $breach->risk === null ? 'assess and, if needed, report' : 'report' }} by {{ $breach->reportBy()->format('D j M, H:i') }}</span>
                @endif
            </p>
        </div>
    </div>

    @php($handles = auth()->user()->can('breaches.manage') && $breach->isOpen())
    <div @class(['ticket-layout' => $handles])>
        <div>
            <dl class="facts card">
                <dt>What happened</dt><dd>{!! nl2br(e($breach->description)) !!}</dd>
                <dt>Discovered</dt><dd>{{ $breach->discovered_at->format('D j M Y, H:i') }}</dd>
                <dt>Reported by</dt><dd>{{ $breach->reportedBy?->name ?? '—' }} on {{ $breach->created_at->format('j M Y, H:i') }}</dd>
                <dt>Data</dt><dd>{{ $breach->data_affected ?? 'Not known yet' }}</dd>
                <dt>People affected</dt><dd>{{ $breach->people_affected === null ? 'Not known yet' : number_format($breach->people_affected) }}</dd>
                <dt>Risk</dt><dd>{{ $breach->riskLabel() }}@if ($breach->risk_reason) <div class="muted small">{{ $breach->risk_reason }}</div>@endif</dd>
                @if ($breach->handledBy) <dt>Handled by</dt><dd>{{ $breach->handledBy->name }}</dd> @endif
                <dt>Contained</dt><dd>{{ $breach->contained_at?->format('j M Y, H:i') ?? 'Not yet' }}</dd>
                @if ($breach->mustBeReported() || $breach->reported_at)
                    <dt>Regulator</dt>
                    <dd>
                        @if ($breach->reported_at)
                            Reported {{ $breach->reported_at->format('j M Y, H:i') }}, reference {{ $breach->regulator_reference }}
                            @if ($breach->late_reason) <div class="muted small">Late: {{ $breach->late_reason }}</div> @endif
                        @else
                            Not reported yet: due by {{ $breach->reportBy()->format('D j M, H:i') }}
                        @endif
                    </dd>
                @endif
                @if ($breach->mustTellPeople()) <dt>People told</dt><dd>{{ $breach->people_told_on?->format('j M Y') ?? 'Not yet' }}</dd> @endif
                @if ($breach->closed_on) <dt>Closed</dt><dd>{{ $breach->closed_on->format('j M Y') }}</dd> @endif
                @if ($breach->lessons) <dt>Lessons</dt><dd>{!! nl2br(e($breach->lessons)) !!}</dd> @endif
            </dl>
        </div>

        @if ($handles)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('data-breaches.assess', $breach) }}" class="card">
                    @csrf
                    <h3 class="sub-title">{{ $breach->risk === null ? 'Assess the risk' : 'Change the assessment' }}</h3>
                    <label class="field">
                        <span>Risk to the people affected</span>
                        <select name="risk" required>
                            @foreach (\App\Models\DataBreach::RISKS as $key => $label)
                                <option value="{{ $key }}" @selected(old('risk', $breach->risk) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Why <small class="muted">(needed when not reporting it)</small></span>
                        <textarea name="risk_reason" rows="2" maxlength="500" @error('risk_reason', 'assess') aria-invalid="true" @enderror>{{ old('risk_reason', $breach->risk_reason) }}</textarea>
                        @error('risk_reason', 'assess') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>People affected</span>
                            <input type="number" name="people_affected" min="0" value="{{ old('people_affected', $breach->people_affected) }}">
                        </label>
                        <label class="field">
                            <span>Data</span>
                            <input type="text" name="data_affected" maxlength="1000" value="{{ old('data_affected', $breach->data_affected) }}">
                        </label>
                    </div>
                    <button type="submit" class="btn btn-sm">Save</button>
                </form>

                @unless ($breach->contained_at)
                    <form method="POST" action="{{ route('data-breaches.contain', $breach) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Contained</h3>
                        <label class="field">
                            <span>When</span>
                            <input type="datetime-local" name="contained_at" required value="{{ old('contained_at', now()->format('Y-m-d\TH:i')) }}" @error('contained_at', 'contain') aria-invalid="true" @enderror>
                            @error('contained_at', 'contain') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Mark as contained</button>
                    </form>
                @endunless

                @if ($breach->mustBeReported() && ! $breach->reported_at)
                    <form method="POST" action="{{ route('data-breaches.report', $breach) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Reported to the regulator</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>When</span>
                                <input type="datetime-local" name="reported_at" required value="{{ old('reported_at', now()->format('Y-m-d\TH:i')) }}" @error('reported_at', 'report') aria-invalid="true" @enderror>
                                @error('reported_at', 'report') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Their reference</span>
                                <input type="text" name="regulator_reference" required maxlength="60" value="{{ old('regulator_reference') }}" @error('regulator_reference', 'report') aria-invalid="true" @enderror>
                                @error('regulator_reference', 'report') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <label class="field">
                            <span>Why it was late <small class="muted">(after 72 hours)</small></span>
                            <textarea name="late_reason" rows="2" maxlength="500" @error('late_reason', 'report') aria-invalid="true" @enderror>{{ old('late_reason') }}</textarea>
                            @error('late_reason', 'report') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>
                @endif

                @if ($breach->mustTellPeople() && ! $breach->people_told_on)
                    <form method="POST" action="{{ route('data-breaches.tell', $breach) }}" class="card">
                        @csrf
                        <h3 class="sub-title">People affected told</h3>
                        <label class="field">
                            <span>On</span>
                            <input type="date" name="people_told_on" required value="{{ old('people_told_on', today()->toDateString()) }}" @error('people_told_on', 'tell') aria-invalid="true" @enderror>
                            @error('people_told_on', 'tell') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>
                @endif

                <form method="POST" action="{{ route('data-breaches.close', $breach) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Close it</h3>
                    @if ($breach->stillToDo() !== [])
                        <p class="muted small">Still to do: {{ implode(' ', $breach->stillToDo()) }}</p>
                    @endif
                    <label class="field">
                        <span>What was learnt and what changes</span>
                        <textarea name="lessons" rows="3" maxlength="1000" @error('lessons', 'close') aria-invalid="true" @enderror>{{ old('lessons') }}</textarea>
                        @error('lessons', 'close') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Close</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
