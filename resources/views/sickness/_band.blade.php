@php($band = \App\Services\SicknessAbsence::BANDS[$row['band']])
<span @class(['pill', 'pill-fail' => in_array($row['band'], ['formal', 'review'], true), 'status-closed' => $row['band'] === 'none'])>{{ $band['label'] }}</span>
