{{-- Replace or take back one issue; $backToPerson / $backToTab say where to come back to. --}}
@if ($issue->returned_on === null)
    @can('ppe.edit')
        <span class="row-actions">
            @can('ppe.create')
                <form method="POST" action="{{ route('ppe.replace', $issue) }}" data-confirm="Take back the old {{ strtolower($issue->kindLabel()) }} and give {{ $issue->person?->name ?? 'them' }} a new one?">
                    @csrf
                    <input type="hidden" name="back_to_person" value="{{ $backToPerson ?? '' }}">
                    <input type="hidden" name="back_to_tab" value="{{ $backToTab ?? '' }}">
                    <button type="submit" class="link-btn small">Replace</button>
                </form>
            @endcan
            <form method="POST" action="{{ route('ppe.returned', $issue) }}">
                @csrf
                <input type="hidden" name="back_to_person" value="{{ $backToPerson ?? '' }}">
                <input type="hidden" name="back_to_tab" value="{{ $backToTab ?? '' }}">
                <button type="submit" class="link-btn small">Handed back</button>
            </form>
        </span>
    @endcan
@endif
