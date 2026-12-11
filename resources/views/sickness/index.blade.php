@extends('layouts.app')

@section('title', 'Sickness absence')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Sickness absence</h2>
            <p class="page-sub">
                Approved sick leave over the last {{ \App\Services\SicknessAbsence::WEEKS }} weeks and the Bradford score: spells × spells × days, so frequent short absences count for more than one long one.
                {{ $seesAll ? 'Everyone with sickness on record is listed.' : 'You see your own record and those of the people who report to you.' }}
            </p>
        </div>
    </div>

    <p class="muted small">
        @foreach (array_reverse(\App\Services\SicknessAbsence::BANDS) as $band)
            {{ $band['label'] }} from {{ $band['from'] }}@if (! $loop->last) · @endif
        @endforeach
    </p>

    @if ($rows->isEmpty())
        <div class="empty-state"><p><strong>No sickness on record.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Person</th><th>Spells</th><th>Days</th><th>Bradford score</th><th>Stage</th><th>Last absence</th></tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td><a href="{{ route('sickness.show', $row['user']) }}">{{ $row['user']->name }}</a></td>
                            <td>{{ $row['spellCount'] }}</td>
                            <td>{{ $row['days'] }}</td>
                            <td><strong>{{ $row['score'] }}</strong></td>
                            <td class="nowrap">@include('sickness._band')</td>
                            <td class="nowrap">{{ $row['spells'] === [] ? '—' : end($row['spells'])['to']->format('j M Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
