@extends('layouts.app')

@section('title', $renewal->name)

@section('content')
    <a href="{{ route('renewals.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Domains and certificates</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $renewal->name }}</h2>
            <p class="page-sub">
                {{ $renewal->kindLabel() }}
                @if ($renewal->isActive())
                    · <span @class(['due-badge', 'is-overdue' => $renewal->isExpired() || $renewal->isExpiringSoon()])>{{ $renewal->isExpired() ? 'ran out' : 'runs out' }} {{ $renewal->expires_on->format('D j M Y') }}</span>
                @else
                    · <span class="pill status-closed">Retired {{ $renewal->retired_on?->format('j M Y') }}</span>
                @endif
            </p>
        </div>
    </div>

    @php($edits = auth()->user()->can('renewals.edit') && $renewal->isActive())
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                <dt>Registrar or issuer</dt><dd>{{ $renewal->provider ?? '—' }}</dd>
                <dt>Used for</dt><dd>{{ $renewal->used_for ?? '—' }}</dd>
                <dt>Renews</dt><dd>{{ $renewal->auto_renews ? 'By itself' : 'By hand' }}</dd>
                <dt>Who renews it</dt><dd>{{ $renewal->owner?->name ?? 'Nobody named' }}</dd>
                @if (! $renewal->isActive()) <dt>Why retired</dt><dd>{{ $renewal->retired_reason }}</dd> @endif
            </dl>

            <h3 class="sub-title">Renewals</h3>
            @if ($renewal->logs->isEmpty())
                <p class="muted">None recorded yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Renewed</th><th>From</th><th>To</th><th>By</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach ($renewal->logs as $log)
                                <tr>
                                    <td class="nowrap">{{ $log->renewed_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $log->previous_expires_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $log->expires_on->format('j M Y') }}</td>
                                    <td>{{ $log->renewedBy?->name ?? '—' }}</td>
                                    <td>{{ $log->note }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if ($edits)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('renewals.renew', $renewal) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Renewed</h3>
                    <label class="field">
                        <span>Now runs out on</span>
                        <input type="date" name="expires_on" required value="{{ old('expires_on') }}" @error('expires_on', 'renew') aria-invalid="true" @enderror>
                        @error('expires_on', 'renew') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small class="muted">(optional)</small></span>
                        <input type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="e.g. 2 years, order 55120">
                    </label>
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </form>

                <details class="card action-done" @if ($errors->details->any()) open @endif>
                    <summary>Change the details</summary>
                    <form method="POST" action="{{ route('renewals.update', $renewal) }}">
                        @csrf
                        @method('PUT')
                        @include('renewals._fields', ['bag' => 'details'])
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>
                </details>

                <details class="card action-done" @if ($errors->retire->any()) open @endif>
                    <summary>No longer needed</summary>
                    <form method="POST" action="{{ route('renewals.retire', $renewal) }}">
                        @csrf
                        <label class="field">
                            <span>Why</span>
                            <input type="text" name="retired_reason" maxlength="300" @error('retired_reason', 'retire') aria-invalid="true" @enderror>
                            @error('retired_reason', 'retire') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Retire it</button>
                    </form>
                </details>
            </aside>
        @endif
    </div>
@endsection
