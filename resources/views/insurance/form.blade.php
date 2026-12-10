@extends('layouts.app')

@section('title', $policy->exists ? 'Edit policy' : 'Add a policy')

@section('content')
    <a href="{{ $policy->exists ? route('insurance.show', $policy) : route('insurance.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> {{ $policy->exists ? $policy->label() : 'Insurance' }}</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $policy->exists ? 'Edit policy' : 'Add a policy' }}</h2>
        </div>
    </div>

    @php $pounds = fn (?int $cents): ?string => $cents === null ? null : number_format($cents / 100, 2, '.', ''); @endphp
    <form method="POST" action="{{ $policy->exists ? route('insurance.update', $policy) : route('insurance.store') }}" class="narrow-form">
        @csrf
        @if ($policy->exists) @method('PUT') @endif
        <div class="card">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Cover</span>
                    <select name="kind" required>
                        @foreach (\App\Models\InsurancePolicy::KINDS as $key => $label)
                            <option value="{{ $key }}" @selected(old('kind', $policy->kind) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Policy number</span>
                    <input type="text" name="policy_number" required maxlength="60" value="{{ old('policy_number', $policy->policy_number) }}" @error('policy_number') aria-invalid="true" @enderror>
                    @error('policy_number') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Insurer</span>
                    <input type="text" name="insurer" required maxlength="120" value="{{ old('insurer', $policy->insurer) }}" @error('insurer') aria-invalid="true" @enderror>
                    @error('insurer') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Broker <small class="muted">(optional)</small></span>
                    <input type="text" name="broker" maxlength="120" value="{{ old('broker', $policy->broker) }}" @error('broker') aria-invalid="true" @enderror>
                    @error('broker') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <label class="field">
                <span>What it covers <small class="muted">(optional)</small></span>
                <textarea name="cover" rows="2" maxlength="500">{{ old('cover', $policy->cover) }}</textarea>
                @error('cover') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Starts</span>
                    <input type="date" name="starts_on" required value="{{ old('starts_on', $policy->starts_on?->toDateString()) }}" @error('starts_on') aria-invalid="true" @enderror>
                    @error('starts_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Ends</span>
                    <input type="date" name="ends_on" required value="{{ old('ends_on', $policy->ends_on?->toDateString()) }}" @error('ends_on') aria-invalid="true" @enderror>
                    @error('ends_on') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Premium, £</span>
                    <input type="text" name="premium" required inputmode="decimal" value="{{ old('premium', $pounds($policy->premium_cents)) }}" @error('premium') aria-invalid="true" @enderror>
                    @error('premium') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Excess, £ <small class="muted">(optional)</small></span>
                    <input type="text" name="excess" inputmode="decimal" value="{{ old('excess', $pounds($policy->excess_cents)) }}" @error('excess') aria-invalid="true" @enderror>
                    @error('excess') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Sum insured, £ <small class="muted">(optional)</small></span>
                    <input type="text" name="sum_insured" inputmode="decimal" value="{{ old('sum_insured', $pounds($policy->sum_insured_cents)) }}" @error('sum_insured') aria-invalid="true" @enderror>
                    @error('sum_insured') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Looked after by <small class="muted">(optional)</small></span>
                    <select name="owner_id">
                        <option value="">—</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected((string) old('owner_id', $policy->owner_id) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                    @error('owner_id') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">{{ $policy->exists ? 'Save' : 'Add policy' }}</button>
        </div>
    </form>

    @if ($policy->exists)
        @can('insurance.delete')
            <form method="POST" action="{{ route('insurance.destroy', $policy) }}" class="narrow-form" data-confirm="Remove this policy and its claims?">
                @csrf @method('DELETE')
                <button type="submit" class="link-btn danger">Remove this policy</button>
            </form>
        @endcan
    @endif
@endsection
