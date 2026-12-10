@extends('layouts.app')

@section('title', $policy->label())

@section('content')
    <a href="{{ route('insurance.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Insurance</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ \App\Models\InsurancePolicy::KINDS[$policy->kind] ?? $policy->kind }}</h2>
            <p class="page-sub">
                {{ $policy->insurer }} · {{ $policy->policy_number }}
                @if ($policy->isExpired()) <span class="pill status-closed">Ended</span>
                @elseif ($policy->renewsSoon()) <span class="due-badge is-due-today">renews {{ $policy->ends_on->format('j M') }}</span>
                @endif
            </p>
        </div>
        @can('insurance.edit')
            <div class="page-head-actions">
                <a href="{{ route('insurance.edit', $policy) }}" class="btn">Edit</a>
            </div>
        @endcan
    </div>

    @php($edits = auth()->user()->can('insurance.edit'))
    @php($pounds = fn (?int $cents): ?string => $cents === null ? null : \App\Models\PurchaseOrder::money($cents))
    <div @class(['ticket-layout' => $edits])>
        <div>
            <dl class="facts card">
                <dt>In force</dt><dd>{{ $policy->starts_on->format('j M Y') }} to {{ $policy->ends_on->format('j M Y') }}</dd>
                <dt>Premium</dt><dd>{{ $pounds($policy->premium_cents) }}</dd>
                @if ($policy->excess_cents !== null) <dt>Excess</dt><dd>{{ $pounds($policy->excess_cents) }}</dd> @endif
                @if ($policy->sum_insured_cents !== null) <dt>Sum insured</dt><dd>{{ $pounds($policy->sum_insured_cents) }}</dd> @endif
                @if ($policy->broker) <dt>Broker</dt><dd>{{ $policy->broker }}</dd> @endif
                @if ($policy->cover) <dt>Covers</dt><dd>{!! nl2br(e($policy->cover)) !!}</dd> @endif
                @if ($policy->owner) <dt>Looked after by</dt><dd>{{ $policy->owner->name }}</dd> @endif
            </dl>
            <x-attachments type="insurance_policy" :id="$policy->id" title="Policy documents" class="attachments-spaced" />

            <h3 class="sub-title">Claims</h3>
            @if ($policy->claims->isEmpty())
                <div class="empty-state"><p><strong>No claims on this policy.</strong></p></div>
            @else
                @foreach ($policy->claims as $claim)
                    <div class="card" id="claim-{{ $claim->id }}">
                        <p>
                            <strong>{{ $claim->incident_on->format('j M Y') }}</strong> ·
                            <span @class(['pill', 'status-waiting' => $claim->status === 'submitted', 'pill-pass' => $claim->status === 'settled', 'pill-fail' => $claim->status === 'rejected', 'status-closed' => $claim->status === 'withdrawn'])>{{ \App\Models\InsuranceClaim::STATUSES[$claim->status] }}</span>
                            @if ($claim->needsChasing()) <span class="due-badge is-overdue">chase</span> @endif
                        </p>
                        <p>{!! nl2br(e($claim->description)) !!}</p>
                        <p class="muted small">
                            {{ collect([
                                $claim->estimate_cents !== null ? 'Estimate '.$pounds($claim->estimate_cents) : null,
                                $claim->claim_reference ? 'Claim '.$claim->claim_reference : null,
                                $claim->submitted_on ? 'made '.$claim->submitted_on->format('j M Y') : null,
                                $claim->settled_cents !== null ? 'paid '.$pounds($claim->settled_cents) : null,
                                $claim->closed_on ? 'closed '.$claim->closed_on->format('j M Y') : null,
                            ])->filter()->implode(' · ') }}
                        </p>
                        @if ($claim->outcome_note) <p class="muted small">{{ $claim->outcome_note }}</p> @endif

                        @if ($edits && $claim->isOpen())
                            @php($bag = 'claim'.$claim->id)
                            @foreach ($errors->{$bag}->all() as $message) <p class="field-error">{{ $message }}</p> @endforeach
                            @if ($claim->status === 'open')
                                <details class="action-done" @if ($errors->{$bag}->any()) open @endif>
                                    <summary class="link-btn small">Made to the insurer</summary>
                                    <form method="POST" action="{{ route('insurance.claims.update', $claim) }}" class="action-done-form rtw-form">
                                        @csrf
                                        <input type="hidden" name="move" value="submit">
                                        <label class="field"><span>Their claim number</span><input type="text" name="claim_reference" required maxlength="60" value="{{ old('claim_reference') }}"></label>
                                        <label class="field"><span>Made on</span><input type="date" name="submitted_on" required max="{{ today()->toDateString() }}" value="{{ old('submitted_on', today()->toDateString()) }}"></label>
                                        <button type="submit" class="btn btn-sm">Save</button>
                                    </form>
                                </details>
                            @else
                                <details class="action-done" @if ($errors->{$bag}->any()) open @endif>
                                    <summary class="link-btn small">Settled</summary>
                                    <form method="POST" action="{{ route('insurance.claims.update', $claim) }}" class="action-done-form rtw-form">
                                        @csrf
                                        <input type="hidden" name="move" value="settle">
                                        <label class="field"><span>Paid, £</span><input type="text" name="settled" required inputmode="decimal" value="{{ old('settled') }}"></label>
                                        <button type="submit" class="btn btn-sm">Save</button>
                                    </form>
                                </details>
                                <details class="action-done">
                                    <summary class="link-btn small">Turned down</summary>
                                    <form method="POST" action="{{ route('insurance.claims.update', $claim) }}" class="action-done-form rtw-form">
                                        @csrf
                                        <input type="hidden" name="move" value="reject">
                                        <label class="field"><span>Why</span><input type="text" name="outcome_note" required maxlength="500"></label>
                                        <button type="submit" class="btn btn-sm">Save</button>
                                    </form>
                                </details>
                            @endif
                            <form method="POST" action="{{ route('insurance.claims.update', $claim) }}" class="inline-form" data-confirm="Withdraw this claim?">
                                @csrf
                                <input type="hidden" name="move" value="withdraw">
                                <button type="submit" class="link-btn small danger">Withdraw</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            @endif
        </div>

        @if ($edits)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('insurance.claims.store', $policy) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record a claim</h3>
                    <label class="field">
                        <span>When it happened</span>
                        <input type="date" name="incident_on" required max="{{ today()->toDateString() }}" value="{{ old('incident_on') }}" @error('incident_on', 'claim') aria-invalid="true" @enderror>
                        @error('incident_on', 'claim') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What happened</span>
                        <textarea name="description" rows="3" required maxlength="1000" @error('description', 'claim') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                        @error('description', 'claim') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Rough cost, £ <small class="muted">(optional)</small></span>
                        <input type="text" name="estimate" inputmode="decimal" value="{{ old('estimate') }}" @error('estimate', 'claim') aria-invalid="true" @enderror>
                        @error('estimate', 'claim') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Record claim</button>
                </form>

                <form method="POST" action="{{ route('insurance.renew', $policy) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Renewed</h3>
                    <p class="muted small">Moves it on to {{ $policy->ends_on->copy()->addDay()->format('j M Y') }} – {{ $policy->ends_on->copy()->addYearNoOverflow()->format('j M Y') }}.</p>
                    <input type="hidden" name="ends_on" value="{{ $policy->ends_on->toDateString() }}">
                    <label class="field">
                        <span>New premium, £</span>
                        <input type="text" name="premium" required inputmode="decimal" value="{{ old('premium') }}" @error('premium', 'renew') aria-invalid="true" @enderror>
                        @error('premium', 'renew') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>New policy number <small class="muted">(if it changed)</small></span>
                        <input type="text" name="policy_number" maxlength="60" value="{{ old('policy_number') }}">
                    </label>
                    @error('ends_on', 'renew') <p class="field-error">{{ $message }}</p> @enderror
                    <button type="submit" class="btn">Record renewal</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
