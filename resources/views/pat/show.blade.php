@extends('layouts.app')

@section('title', $appliance->asset_code)

@section('content')
    <a href="{{ route('pat.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> PAT testing</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $appliance->asset_code }} {{ $appliance->description }}</h2>
            <p class="page-sub">{{ $appliance->place() ?: 'No location' }} · tested {{ mb_strtolower(\App\Models\PatAppliance::RETEST_MONTHS[$appliance->retest_months] ?? 'every '.$appliance->retest_months.' months') }} · @include('pat._status')</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Tests</h3>
            @if ($appliance->tests->isEmpty())
                <p class="muted">Never tested.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Result</th><th>Tested by</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach ($appliance->tests as $test)
                                <tr>
                                    <td class="nowrap">{{ $test->tested_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $test->passed, 'pill-fail' => ! $test->passed])>{{ $test->passed ? 'Pass' : 'Fail' }}</span></td>
                                    <td>{{ $test->tested_by }}</td>
                                    <td>{{ $test->note ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($appliance->retired_at === null)
                @can('pat.test')
                    <form method="POST" action="{{ route('pat.tests.store', $appliance) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record a test</h3>
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="tested_on" required max="{{ today()->toDateString() }}" value="{{ old('tested_on', today()->toDateString()) }}" @error('tested_on', 'test') aria-invalid="true" @enderror>
                            @error('tested_on', 'test') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <div class="check-list">
                            <label class="check"><input type="radio" name="passed" value="1" @checked(old('passed', '1') === '1')> Pass</label>
                            <label class="check"><input type="radio" name="passed" value="0" @checked(old('passed') === '0')> Fail</label>
                        </div>
                        <label class="field">
                            <span>Tested by</span>
                            <input type="text" name="tested_by" maxlength="120" required value="{{ old('tested_by', $appliance->lastTest?->tested_by) }}" placeholder="Person or contractor" @error('tested_by', 'test') aria-invalid="true" @enderror>
                            @error('tested_by', 'test') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small class="muted">(why it failed)</small></span>
                            <input type="text" name="note" maxlength="300" value="{{ old('note') }}" @error('note', 'test') aria-invalid="true" @enderror>
                            @error('note', 'test') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save test</button>
                    </form>
                @endcan
            @endif
            @can('pat.edit')
                <form method="POST" action="{{ route('pat.update', $appliance) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('pat._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('pat.retire', $appliance) }}" @unless ($appliance->retired_at) data-confirm="Retire {{ $appliance->asset_code }}? It comes off the register but keeps its test history." @endunless>
                    @csrf
                    <p><button type="submit" class="link-btn {{ $appliance->retired_at ? '' : 'danger' }}">{{ $appliance->retired_at ? 'Put back on the register' : 'Retire this appliance' }}</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
