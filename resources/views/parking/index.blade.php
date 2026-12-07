@extends('layouts.app')

@section('title', 'Parking')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Parking</h2>
            <p class="page-sub">Which vehicles may park where, and until when. Search by registration to check a car.</p>
        </div>
        <div class="page-head-actions">
            @can('parking.create')
                <a href="{{ route('parking.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> Issue a permit</a>
            @endcan
        </div>
    </div>

    <nav class="tabs" aria-label="Parking permits">
        @foreach (\App\Models\ParkingPermit::TABS as $key => $label)
            <a href="{{ route('parking.index', array_filter(['tab' => $key === 'valid' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('parking.index') }}" class="filters">
        @if ($tab !== 'valid') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search permits</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Registration or holder" autocomplete="off">
        </label>
    </form>

    @if ($permits->isEmpty())
        <div class="empty-state">
            <p><strong>{{ $term !== '' ? "No {$tab} permit matches “{$term}”." : 'No permits here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Registration</th><th>Vehicle</th><th>Holder</th><th>Car park</th><th>Valid</th><th></th></tr></thead>
                <tbody>
                    @foreach ($permits as $permit)
                        <tr>
                            <td class="nowrap"><strong class="registration">{{ $permit->registration }}</strong></td>
                            <td>{{ $permit->vehicle ?? '—' }}</td>
                            <td>{{ $permit->holderLabel() }} @if (! $permit->user_id && $permit->holder_name)<small class="muted">visitor</small>@endif</td>
                            <td>{{ $permit->carParkLabel() }}</td>
                            <td class="nowrap">
                                {{ $permit->valid_from->format('j M Y') }} – {{ $permit->valid_until->format('j M Y') }}
                                @include('parking._state')
                                @if ($permit->revoke_reason) <br><small class="muted">{{ $permit->revoke_reason }} — {{ $permit->revokedBy?->name ?? 'someone' }}</small> @endif
                            </td>
                            <td class="nowrap">
                                @can('parking.edit')
                                    @if ($permit->revoked_at === null)
                                        <a href="{{ route('parking.edit', $permit) }}">Edit</a>
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $permits->links() }}
    @endif
@endsection
