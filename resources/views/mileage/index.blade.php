@extends('layouts.app')

@section('title', 'Mileage')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Mileage</h2>
            <p class="page-sub">Claim business journeys in your own vehicle at the HMRC rates: {{ \App\Models\MileageJourney::RATES['car'][0] }}p a mile by car or van for the first {{ number_format(\App\Models\MileageJourney::FULL_RATE_MILES) }} business miles in the tax year and {{ \App\Models\MileageJourney::RATES['car'][1] }}p after, plus {{ \App\Models\MileageJourney::PASSENGER_PENCE }}p a mile for each colleague you take; {{ \App\Models\MileageJourney::RATES['motorcycle'][0] }}p by motorcycle and {{ \App\Models\MileageJourney::RATES['bicycle'][0] }}p by bicycle. Don’t count your normal commute. Each journey is an expense claim, approved like any other.</p>
        </div>
    </div>

    <div class="fire-status">
        <div class="card stat-card"><span class="muted">Car miles in {{ \App\Models\MileageJourney::taxYearLabel($start) }}</span><strong>{{ number_format($carMiles, $carMiles == floor($carMiles) ? 0 : 1) }}</strong><span class="muted small">{{ $carMiles >= \App\Models\MileageJourney::FULL_RATE_MILES ? 'now at the reduced rate' : number_format(\App\Models\MileageJourney::FULL_RATE_MILES - $carMiles, 0).' left at the full rate' }}</span></div>
        <div class="card stat-card"><span class="muted">Approved</span><strong>{{ \App\Models\PurchaseOrder::money($approvedCents) }}</strong></div>
        <div class="card stat-card"><span class="muted">Waiting</span><strong>{{ \App\Models\PurchaseOrder::money($pendingCents) }}</strong></div>
    </div>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('mileage.index') }}" class="filters">
                <label class="field-inline">
                    <span>Tax year</span>
                    <select name="year" onchange="this.form.submit()">
                        @foreach ($years as $year)
                            <option value="{{ $year }}" @selected($start->year === $year)>{{ \App\Models\MileageJourney::taxYearLabel(\Carbon\CarbonImmutable::create($year, 4, 6)) }}</option>
                        @endforeach
                    </select>
                </label>
            </form>
            @if ($journeys->isEmpty())
                <div class="empty-state"><p><strong>No journeys claimed in this tax year.</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Journey</th><th>Miles</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($journeys as $journey)
                                @php $claim = $journey->claim; @endphp
                                <tr>
                                    <td class="nowrap">{{ $journey->travelled_on->format('D j M') }}</td>
                                    <td>
                                        <a href="{{ route('expenses.show', $claim) }}">{{ $journey->route() }}</a>
                                        <span class="muted small">· {{ $journey->purpose }}</span>
                                    </td>
                                    <td class="nowrap">{{ \App\Models\MileageJourney::miles($journey->miles) }} <span class="muted small">{{ mb_strtolower(\App\Models\MileageJourney::VEHICLES[$journey->vehicle] ?? $journey->vehicle) }}</span></td>
                                    <td class="nowrap">{{ $claim->amount() }} <span class="muted small">{{ $journey->breakdown() }}</span></td>
                                    <td class="nowrap">@include('expenses._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('expenses.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('mileage.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Claim a journey</h3>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="travelled_on" required max="{{ today()->toDateString() }}" value="{{ old('travelled_on', today()->toDateString()) }}" @error('travelled_on') aria-invalid="true" @enderror>
                        @error('travelled_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>From</span>
                            <input type="text" name="from_place" maxlength="120" required value="{{ old('from_place') }}" placeholder="e.g. Building C" @error('from_place') aria-invalid="true" @enderror>
                            @error('from_place') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>To</span>
                            <input type="text" name="to_place" maxlength="120" required value="{{ old('to_place') }}" placeholder="e.g. Supplier in Leeds" @error('to_place') aria-invalid="true" @enderror>
                            @error('to_place') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <label class="check"><input type="checkbox" name="is_return" value="1" @checked(old('is_return'))> And back again (doubles the miles)</label>
                    <label class="field">
                        <span>What for</span>
                        <input type="text" name="purpose" maxlength="150" required value="{{ old('purpose') }}" placeholder="e.g. Quarterly review meeting" @error('purpose') aria-invalid="true" @enderror>
                        @error('purpose') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Miles <small class="muted">(one way)</small></span>
                            <input type="number" name="miles" step="0.1" min="0.1" max="{{ \App\Models\MileageJourney::MAX_MILES }}" required value="{{ old('miles') }}" @error('miles') aria-invalid="true" @enderror>
                            @error('miles') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>In</span>
                            <select name="vehicle">
                                @foreach (\App\Models\MileageJourney::VEHICLES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('vehicle', 'car') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>Colleagues with you <small class="muted">(car or van only)</small></span>
                        <input type="number" name="passengers" min="0" max="{{ \App\Models\MileageJourney::MAX_PASSENGERS }}" value="{{ old('passengers', 0) }}" @error('passengers') aria-invalid="true" @enderror>
                        @error('passengers') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Claim</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
