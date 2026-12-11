@extends('layouts.app')

@section('title', 'Building certificates')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Building certificates</h2>
            <p class="page-sub">The certificate in force for each building: gas safety, electrical installation, EPC, fire alarm and sprinkler services and more. Record the new one when it is renewed; the older one is kept as history.</p>
        </div>
    </div>

    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['unsatisfactory'] ?? 0) > 0])><span class="muted">Unsatisfactory</span><strong>{{ $counts['unsatisfactory'] ?? 0 }}</strong></div>
        <div @class(['card', 'stat-card', 'is-bad' => ($counts['expired'] ?? 0) > 0])><span class="muted">Expired</span><strong>{{ $counts['expired'] ?? 0 }}</strong></div>
        <div class="card stat-card"><span class="muted">Expiring in {{ \App\Models\BuildingCertificate::EXPIRING_DAYS }} days</span><strong>{{ $counts['expiring'] ?? 0 }}</strong></div>
    </div>

    <nav class="tabs" aria-label="Building certificates">
        @foreach (\App\Http\Controllers\BuildingCertificateController::TABS as $key => $label)
            <a href="{{ route('building-certificates.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('building-certificates.index') }}" class="filters">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="field-inline directory-search">
                    <span class="sr-only">Search certificates</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Building, certificate or reference" autocomplete="off">
                </label>
            </form>
            @if ($certificates->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'attention' && $search === '' ? 'Every certificate is satisfactory and in date.' : 'No certificates here.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Building</th><th>Certificate</th><th>Issued by</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($certificates as $certificate)
                                <tr>
                                    <td>{{ $certificate->building->name }}</td>
                                    <td><a href="{{ route('building-certificates.show', $certificate) }}">{{ $certificate->label() }}</a> @if ($certificate->reference) <span class="muted small">{{ $certificate->reference }}</span> @endif</td>
                                    <td>{{ $certificate->issued_by }}</td>
                                    <td class="nowrap">@include('building-certificates._status')</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        @can('building_certificates.edit')
            <aside class="ticket-sidebar">
                @include('building-certificates._form', ['heading' => 'Record a certificate', 'preset' => null])
            </aside>
        @endcan
    </div>
@endsection
