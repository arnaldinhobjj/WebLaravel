@extends('layouts.app')

@section('title', $fridge->name)

@section('content')
    <a href="{{ route('fridges.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Fridges</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $fridge->name }}</h2>
            <p class="page-sub">{{ $fridge->kindLabel() }}@if ($fridge->place()) · {{ $fridge->place() }}@endif · safe {{ $fridge->range() }}@if ($fridge->retired_at) · <span class="pill status-closed">No longer checked</span>@endif</p>
        </div>
        @if ($fridge->retired_at === null)
            @can('fridges.log') <div class="page-actions">@include('fridges._log')</div> @endcan
        @endif
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Last {{ \App\Http\Controllers\FridgeController::HISTORY_DAYS }} days</h3>
            @if ($readings->isEmpty())
                <p class="muted">No readings.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>When</th><th class="num">Reading</th><th>By</th><th>Action</th></tr></thead>
                        <tbody>
                            @foreach ($readings as $reading)
                                <tr>
                                    <td class="nowrap">{{ $reading->taken_at->format('D j M, H:i') }}</td>
                                    <td class="num"><span @class(['pill', 'pill-pass' => $reading->in_range, 'pill-fail' => ! $reading->in_range])>{{ \App\Models\Fridge::celsius($reading->temperature_c) }}</span></td>
                                    <td>{{ $reading->user?->name ?? '—' }}</td>
                                    <td>{{ $reading->action ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('fridges.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('fridges.update', $fridge) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('fridges._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('fridges.retire', $fridge) }}" @unless ($fridge->retired_at) data-confirm="Stop checking {{ $fridge->name }}? Its readings are kept." @endunless>
                    @csrf
                    <p><button type="submit" class="link-btn {{ $fridge->retired_at ? '' : 'danger' }}">{{ $fridge->retired_at ? 'Start checking it again' : 'Stop checking this fridge' }}</button></p>
                </form>
            </aside>
        @endcan
    </div>
@endsection
