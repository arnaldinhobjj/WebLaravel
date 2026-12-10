@extends('layouts.app')

@section('title', 'Right to work: '.$person->name)

@section('content')
    <a href="{{ route('right-to-work.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Right to work</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Right to work: {{ $person->name }}</h2>
            <p class="page-sub">@if ($person->started_on) Started {{ $person->started_on->format('j M Y') }} · @endif @include('right-to-work._status')</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Checks</h3>
            @if ($checks->isEmpty())
                <p class="muted">No check on file.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Checked</th><th>How</th><th>Against</th><th>Permission</th><th>Notes</th></tr></thead>
                        <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_on->format('j M Y') }} <div class="muted small">{{ $check->checkedBy?->name }}</div></td>
                                    <td>{{ \App\Models\RightToWorkCheck::METHODS[$check->method] ?? $check->method }}</td>
                                    <td>{{ \App\Models\RightToWorkCheck::DOCUMENTS[$check->document] ?? $check->document }}</td>
                                    <td class="nowrap">{{ $check->expires_on ? 'Until '.$check->expires_on->format('j M Y') : 'No time limit' }}</td>
                                    <td>{{ $check->notes }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('right_to_work.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('right-to-work.store', $person) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a check</h3>
                    <label class="field">
                        <span>Checked on</span>
                        <input type="date" name="checked_on" required max="{{ today()->toDateString() }}" value="{{ old('checked_on', today()->toDateString()) }}" @error('checked_on', 'check') aria-invalid="true" @enderror>
                        @error('checked_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How</span>
                        <select name="method">
                            @foreach (\App\Models\RightToWorkCheck::METHODS as $value => $label)
                                <option value="{{ $value }}" @selected(old('method', 'manual') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Against</span>
                        <select name="document">
                            @foreach (\App\Models\RightToWorkCheck::DOCUMENTS as $value => $label)
                                <option value="{{ $value }}" @selected(old('document', 'passport_uk') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <fieldset class="field">
                        <legend>Permission to work</legend>
                        <label class="check"><input type="radio" name="permission" value="unlimited" @checked(old('permission', 'unlimited') === 'unlimited')> No time limit</label>
                        <label class="check"><input type="radio" name="permission" value="time_limited" @checked(old('permission') === 'time_limited')> Time-limited, until:</label>
                        <input type="date" name="expires_on" value="{{ old('expires_on') }}" aria-label="Permission runs out on" @error('expires_on', 'check') aria-invalid="true" @enderror>
                        @error('expires_on', 'check') <p class="field-error">{{ $message }}</p> @enderror
                    </fieldset>
                    <label class="field">
                        <span>Notes <small class="muted">(optional; don’t copy document numbers here)</small></span>
                        <textarea name="notes" rows="2" maxlength="300">{{ old('notes') }}</textarea>
                    </label>
                    <button type="submit" class="btn btn-primary">Save check</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
