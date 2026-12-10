@extends('layouts.app')

@section('title', $certificate->label().' · '.$certificate->building->name)

@section('content')
    <a href="{{ route('building-certificates.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Building certificates</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $certificate->label() }} · {{ $certificate->building->name }}</h2>
            <p class="page-sub">
                Issued {{ $certificate->issued_on->format('j M Y') }}@if ($certificate->issued_by) by {{ $certificate->issued_by }}@endif
                @if ($certificate->reference) · {{ $certificate->reference }} @endif
                · @if ($isCurrent) @include('building-certificates._status') @else <span class="pill status-closed">Superseded</span> @endif
            </p>
            @if ($certificate->notes)
                <p>{{ $certificate->notes }}</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">History</h3>
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Issued</th><th>Expires</th><th>Outcome</th><th>Issued by</th><th>Recorded by</th></tr></thead>
                    <tbody>
                        @foreach ($history as $entry)
                            <tr>
                                <td class="nowrap">@if ($entry->is($certificate)) <strong>{{ $entry->issued_on->format('j M Y') }}</strong> @else <a href="{{ route('building-certificates.show', $entry) }}">{{ $entry->issued_on->format('j M Y') }}</a> @endif</td>
                                <td class="nowrap">{{ $entry->expires_on->format('j M Y') }}</td>
                                <td><span @class(['pill', 'pill-pass' => $entry->satisfactory, 'pill-fail' => ! $entry->satisfactory])>{{ $entry->satisfactory ? 'Satisfactory' : 'Unsatisfactory' }}</span></td>
                                <td>{{ $entry->issued_by }}</td>
                                <td>{{ $entry->user?->name }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-attachments type="building_certificate" :id="$certificate->id" title="Certificate files" class="attachments-spaced" />
        </div>
        @can('building_certificates.edit')
            <aside class="ticket-sidebar">
                @include('building-certificates._form', ['heading' => 'Record the renewal', 'preset' => $certificate])
                <form method="POST" action="{{ route('building-certificates.destroy', $certificate) }}" class="card" data-confirm="Remove this certificate? Only do this if it was recorded by mistake.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link-btn">Remove this certificate (recorded by mistake)</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
