@extends('layouts.app')

@section('title', 'Sickness absence: '.$person->name)

@section('content')
    <a href="{{ route('sickness.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Sickness absence</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Sickness absence: {{ $person->name }}</h2>
            <p class="page-sub">Last {{ \App\Services\SicknessAbsence::WEEKS }} weeks · {{ $row['spellCount'] }} {{ str('spell')->plural($row['spellCount']) }}, {{ $row['days'] }} {{ str('day')->plural($row['days']) }} · Bradford score {{ $row['score'] }} · @include('sickness._band')</p>
        </div>
    </div>

    @if ($row['spells'] === [])
        <p class="muted">No sick leave in the last {{ \App\Services\SicknessAbsence::WEEKS }} weeks.</p>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>From</th><th>To</th><th>Working days</th></tr></thead>
                <tbody>
                    @foreach (array_reverse($row['spells']) as $spell)
                        <tr><td class="nowrap">{{ $spell['from']->format('D j M Y') }}</td><td class="nowrap">{{ $spell['to']->format('D j M Y') }}</td><td>{{ $spell['days'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted small">Back-to-back sick leave, including over a weekend, counts as one spell.</p>
    @endif
@endsection
