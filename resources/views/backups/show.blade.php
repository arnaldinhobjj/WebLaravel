@extends('layouts.app')

@section('title', $job->name)

@section('content')
    <a href="{{ route('backups.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Backups</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $job->name }}</h2>
            <p class="page-sub">
                @if (! $job->isActive()) <span class="pill status-closed">Retired</span>
                @elseif ($job->isFailing()) <span class="pill pill-fail">Failing</span>
                @else <span class="pill status-closed">OK</span>
                @endif
                {{ $job->frequencyLabel() }} to {{ $job->destination }}@if ($job->offsite), with a copy off site @endif
            </p>
        </div>
    </div>

    @php($me = auth()->user())
    @php($checks = $job->mayBeCheckedBy($me))
    @php($edits = $job->isActive() && $me->can('backups.edit'))
    <div @class(['ticket-layout' => $checks || $edits])>
        <div>
            <dl class="facts card">
                <dt>Backs up</dt><dd>{{ $job->covers }}</dd>
                <dt>Looked after by</dt><dd>{{ $job->owner?->name ?? 'Nobody named' }}</dd>
                <dt>Last checked</dt>
                <dd>
                    {{ $job->latestBackupCheck?->checked_on->format('j M Y') ?? 'Never' }}
                    @if ($job->isActive()) · <span @class(['due-badge', 'is-overdue' => $job->isCheckDue()])>next by {{ $job->checkDueOn()->format('j M Y') }}</span> @endif
                </dd>
                <dt>Last test restore</dt>
                <dd>
                    {{ $job->latestRestoreTest?->checked_on->format('j M Y') ?? 'Never' }}@if ($job->latestRestoreTest?->restore_minutes), took {{ $job->latestRestoreTest->restore_minutes }} min @endif
                    @if ($job->isActive()) · <span @class(['due-badge', 'is-overdue' => $job->isRestoreTestDue()])>next by {{ $job->restoreTestDueOn()->format('j M Y') }}</span> @endif
                </dd>
            </dl>

            <h3 class="sub-title">History</h3>
            @if ($history->isEmpty())
                <p class="muted">Nothing recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Check</th><th>Result</th><th>Notes</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($history as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }}</td>
                                    <td>{{ \App\Models\BackupCheck::KINDS[$check->kind] ?? $check->kind }}@if ($check->restore_minutes)<div class="muted small">{{ $check->restore_minutes }} min</div>@endif</td>
                                    <td><span @class(['pill', 'status-closed' => $check->result === 'ok', 'pill-fail' => $check->result === 'failed'])>{{ \App\Models\BackupCheck::RESULTS[$check->result] ?? $check->result }}</span></td>
                                    <td>{{ $check->notes }}</td>
                                    <td>{{ $check->checkedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($checks || $edits)
            <aside class="ticket-sidebar">
                @if ($checks)
                    <form method="POST" action="{{ route('backups.check', $job) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a check</h3>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Check</span>
                                <select name="kind" required>
                                    @foreach (\App\Models\BackupCheck::KINDS as $key => $label)
                                        <option value="{{ $key }}" @selected(old('kind', $job->isRestoreTestDue() && ! $job->isCheckDue() ? 'restore' : 'backup') === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">
                                <span>On</span>
                                <input type="date" name="checked_on" required value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                            </label>
                        </div>
                        @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        <fieldset class="field">
                            <legend>Result</legend>
                            @foreach (\App\Models\BackupCheck::RESULTS as $key => $label)
                                <label class="check"><input type="radio" name="result" value="{{ $key }}" @checked(old('result', 'ok') === $key)> {{ $label }}</label>
                            @endforeach
                        </fieldset>
                        <label class="field">
                            <span>Restore took (minutes) <small class="muted">(test restores)</small></span>
                            <input type="number" name="restore_minutes" min="1" max="10000" value="{{ old('restore_minutes') }}" @error('restore_minutes', 'check') aria-invalid="true" @enderror>
                            @error('restore_minutes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Notes <small class="muted">(needed if it failed)</small></span>
                            <textarea name="notes" rows="3" maxlength="1000" @error('notes', 'check') aria-invalid="true" @enderror>{{ old('notes') }}</textarea>
                            @error('notes', 'check') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </form>
                @endif

                @if ($edits)
                    <details class="card action-done" @if ($errors->details->any()) open @endif>
                        <summary>Change the details</summary>
                        <form method="POST" action="{{ route('backups.update', $job) }}">
                            @csrf
                            @method('PUT')
                            @include('backups._fields', ['bag' => 'details'])
                            <button type="submit" class="btn btn-sm">Save</button>
                        </form>
                    </details>
                    <details class="card action-done">
                        <summary>No longer used</summary>
                        <form method="POST" action="{{ route('backups.retire', $job) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm">Retire it</button>
                        </form>
                    </details>
                @endif
            </aside>
        @endif
    </div>
@endsection
