{{-- A reminder that the incident still has to be reported to HSE, and by when. --}}
@if ($incident->riddorIsOutstanding())
    @php $due = $incident->riddorDueOn(); @endphp
    <span @class(['pill', 'pill-fail' => $due && $due->lt(today()->addDays(3)), 'status-in_progress' => ! $due || ! $due->lt(today()->addDays(3))]) title="{{ \App\Models\Incident::RIDDOR[$incident->riddor_category]['label'] }}">
        RIDDOR {{ $due ? ($due->lt(today()) ? 'report overdue' : 'report due '.$due->format('j M')) : 'report needed' }}
    </span>
@endif
