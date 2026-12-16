@extends('layouts.app')

@section('title', $vehicle->registration)

@section('content')
    <a href="{{ route('fleet.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Fleet</a>

    <div class="page-head">
        <div>
            <h2 class="section-title"><span class="registration">{{ $vehicle->registration }}</span> {{ $vehicle->make_model }}</h2>
            <p class="page-sub">{{ $vehicle->kindLabel() }} · {{ $vehicle->statusLabel() }} · {{ $vehicle->driver ? 'Driven by '.$vehicle->driver->name : 'Pool vehicle' }}</p>
        </div>
        <div class="page-head-actions">
            @if ($vehicle->status === 'active')
                @can('fleet.check')
                    <a href="{{ route('fleet.checks.create', $vehicle) }}" class="btn btn-primary"><x-icon name="list-checks" :size="16" /> Walkaround check</a>
                @endcan
            @endif
            @can('fleet.edit')
                <a href="{{ route('fleet.edit', $vehicle) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Mileage</h3>
            @if ($readings->isEmpty())
                <p class="muted">No readings yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th class="num">Odometer</th><th class="num">Since the one before</th><th>Note</th><th>By</th></tr></thead>
                        <tbody>
                            @foreach ($readings as $reading)
                                @php $previous = $readings->get($loop->index + 1); @endphp
                                <tr>
                                    <td class="nowrap">{{ $reading->read_on->format('j M Y') }}</td>
                                    <td class="num">{{ number_format($reading->odometer) }}</td>
                                    <td class="num">{{ $previous ? '+'.number_format($reading->odometer - $previous->odometer) : '—' }}</td>
                                    <td>{{ $reading->note ?? '' }}</td>
                                    <td>{{ $reading->user?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <h3 class="sub-title" id="fuel">Fuel</h3>
            @if ($fillUps->isEmpty())
                <p class="muted">No fill-ups in the last year.</p>
            @else
                <div class="fuel-months" aria-label="Fuel spend by month">
                    @php $mostInAMonth = max(1, max($fuelByMonth)); @endphp
                    @foreach ($fuelByMonth as $month => $cents)
                        <div class="fuel-month">
                            <span class="fuel-bar" style="height: {{ max(2, round($cents / $mostInAMonth * 60)) }}px"></span>
                            <strong>{{ $cents ? \App\Models\PurchaseOrder::money($cents) : '—' }}</strong>
                            <small class="muted">{{ $month }}</small>
                        </div>
                    @endforeach
                </div>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th class="num">Litres</th><th class="num">Cost</th><th class="num">Per litre</th><th class="num">Odometer</th><th class="num">mpg</th><th>By</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($fillUps as $fillUp)
                                <tr>
                                    <td class="nowrap">{{ $fillUp->filled_on->format('j M Y') }}@unless ($fillUp->full_tank) <span class="muted small">part</span>@endunless</td>
                                    <td class="num">{{ number_format((float) $fillUp->litres, 2) }}</td>
                                    <td class="num">{{ \App\Models\PurchaseOrder::money($fillUp->cost_cents) }}</td>
                                    <td class="num">{{ number_format($fillUp->pencePerLitre(), 1) }}p</td>
                                    <td class="num">{{ $fillUp->odometer === null ? '—' : number_format($fillUp->odometer) }}</td>
                                    <td class="num">{{ isset($mpg[$fillUp->id]) ? number_format($mpg[$fillUp->id], 1) : '—' }}</td>
                                    <td class="nowrap">{{ $fillUp->user?->name ?? '—' }}</td>
                                    <td>
                                        @if ($fillUp->user_id === auth()->id() || auth()->user()->can('fleet.edit'))
                                            <form method="POST" action="{{ route('fleet.fuel.destroy', [$vehicle, $fillUp]) }}" data-confirm="Remove this fill-up?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            <h3 class="sub-title" id="checks">Walkaround checks</h3>
            @if ($checks->isEmpty())
                <p class="muted">No checks yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th>By</th><th>Result</th></tr></thead>
                        <tbody>
                            @foreach ($checks as $check)
                                <tr>
                                    <td class="nowrap">{{ $check->checked_at->format('j M Y, H:i') }}</td>
                                    <td class="nowrap">{{ $check->user?->name ?? '—' }}</td>
                                    <td>
                                        @if ($check->defects === [])
                                            <span class="pill pill-pass">All OK</span>
                                        @else
                                            <span class="pill pill-fail">{{ $check->safe_to_drive ? 'Defect' : 'Not safe to drive' }}</span>
                                            {{ implode(', ', $check->defectLabels()) }}
                                            @if ($check->note) <br><span class="muted small">{{ $check->note }}</span> @endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($charges->isNotEmpty())
                <h3 class="sub-title" id="penalty-charges">Penalty charges @if ($open = $charges->filter->isOpen()->count()) <span class="pill status-waiting">{{ $open }} open</span> @endif <a href="{{ route('penalty-charges.index', ['tab' => 'all', 'vehicle' => $vehicle->id]) }}" class="link-btn small">All</a></h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Issued</th><th>Offence</th><th>Driver</th><th>Amount</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($charges as $charge)
                                <tr>
                                    <td class="nowrap">{{ $charge->issued_on->format('j M Y') }} <div class="muted small">{{ $charge->reference }}</div></td>
                                    <td>{{ $charge->offence }} <div class="muted small">{{ \App\Models\PenaltyCharge::KINDS[$charge->kind] }} · {{ $charge->issuer }}</div></td>
                                    <td>{{ $charge->driver?->name ?? '—' }}</td>
                                    <td class="nowrap">@include('penalty-charges._amount')</td>
                                    <td><span @class(['pill', 'pill-pass' => $charge->status === 'paid', 'status-closed' => $charge->status === 'cancelled'])>{{ \App\Models\PenaltyCharge::STATUSES[$charge->status] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($vehicle->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($vehicle->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="profile-facts">
                    <dt>MOT</dt><dd>@include('fleet._due', ['date' => $vehicle->mot_due_on])</dd>
                    <dt>Service</dt><dd>@include('fleet._due', ['date' => $vehicle->service_due_on])</dd>
                    <dt>Odometer</dt><dd>{{ $readings->first() ? number_format($readings->first()->odometer) : '—' }}</dd>
                    <dt>This year</dt><dd>{{ $milesThisYear === null ? '—' : number_format($milesThisYear) }}</dd>
                    <dt>Average mpg</dt><dd>{{ $averageMpg === null ? '—' : number_format($averageMpg, 1) }}</dd>
                    <dt>Fuel this month</dt><dd>{{ \App\Models\PurchaseOrder::money(last($fuelByMonth)) }}</dd>
                </dl>
            </div>
            @can('fleet.edit')
                <form method="POST" action="{{ route('fleet.readings.store', $vehicle) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a reading</h3>
                    <label class="field">
                        <span>Date</span>
                        <input type="date" name="read_on" required max="{{ today()->toDateString() }}" value="{{ old('read_on', today()->toDateString()) }}" @error('read_on') aria-invalid="true" @enderror>
                        @error('read_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Odometer</span>
                        <input type="number" name="odometer" min="0" required inputmode="numeric" value="{{ old('odometer') }}" @error('odometer') aria-invalid="true" @enderror>
                        @error('odometer') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Before service">
                    </label>
                    <button type="submit" class="btn btn-primary">Save reading</button>
                </form>
            @endcan
            @if ($vehicle->status === 'active')
                @can('fleet.check')
                    <form method="POST" action="{{ route('fleet.fuel.store', $vehicle) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Log fuel</h3>
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="filled_on" required max="{{ today()->toDateString() }}" value="{{ old('filled_on', today()->toDateString()) }}" @error('filled_on', 'fuel') aria-invalid="true" @enderror>
                            @error('filled_on', 'fuel') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="field-row field-row-2">
                            <label class="field">
                                <span>Litres</span>
                                <input type="number" name="litres" step="0.01" min="0.5" required inputmode="decimal" value="{{ old('litres') }}" @error('litres', 'fuel') aria-invalid="true" @enderror>
                                @error('litres', 'fuel') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                            <label class="field">
                                <span>Cost (£)</span>
                                <input type="number" name="cost" step="0.01" min="0.01" required inputmode="decimal" value="{{ old('cost') }}" @error('cost', 'fuel') aria-invalid="true" @enderror>
                                @error('cost', 'fuel') <p class="field-error">{{ $message }}</p> @enderror
                            </label>
                        </div>
                        <label class="field">
                            <span>Odometer <small>(for mpg)</small></span>
                            <input type="number" name="odometer" min="0" inputmode="numeric" value="{{ old('odometer') }}" @error('odometer', 'fuel') aria-invalid="true" @enderror>
                            @error('odometer', 'fuel') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="check"><input type="hidden" name="full_tank" value="0"><input type="checkbox" name="full_tank" value="1" @checked(old('full_tank', '1') === '1')> Filled to the brim</label>
                        <button type="submit" class="btn btn-primary">Save fill-up</button>
                    </form>
                @endcan
            @endif
            @can('fleet.delete')
                <form method="POST" action="{{ route('fleet.destroy', $vehicle) }}" data-confirm="Remove {{ $vehicle->registration }} and its mileage? Mark it sold instead to keep the record.">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this vehicle</button></p>
                </form>
            @endcan
            <x-custom-field-values area="vehicles" :record="$vehicle" />
        </aside>
    </div>
@endsection
