@extends('layouts.app')

@section('title', $title)

@section('content')
    <a href="{{ $back }}" class="back-link no-print"><x-icon name="arrow-left" :size="16" /> Back</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $title }}</h2>
            <p class="page-sub">{{ $subtitle }} Printed {{ now()->format('D j M Y, H:i') }}.</p>
        </div>
        <button type="button" class="btn btn-primary no-print" data-print><x-icon name="printer" :size="16" /> Print</button>
    </div>

    @if ($groups->isEmpty())
        <div class="empty-state"><p><strong>Nobody to list.</strong></p></div>
    @else
        @foreach ($groups as $kind => $entries)
            <div class="card table-scroll roll-sheet">
                <table class="access-table">
                    <thead>
                        <tr>
                            <th class="tick-cell"><span class="sr-only">Tick</span></th>
                            <th>{{ \App\Models\RollCallEntry::KINDS[$kind] }} ({{ $entries->count() }})</th>
                            <th>Details</th>
                            @if ($withStatus) <th>Status</th> @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $entry)
                            <tr>
                                <td class="tick-cell"><span class="tick-box" aria-hidden="true"></span></td>
                                <td><strong>{{ $entry->name }}</strong></td>
                                <td class="muted">{{ $entry->detail }}</td>
                                @if ($withStatus) <td>{{ \App\Models\RollCallEntry::STATUSES[$entry->status] ?? '' }}</td> @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endif

    <div class="roll-sheet-sign">
        <span>Warden</span>
        <span>Time everyone accounted for</span>
    </div>
@endsection
