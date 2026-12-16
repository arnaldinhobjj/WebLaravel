@extends('layouts.app')

@section('title', 'Contractors on site')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Contractors on site</h2>
            <p class="page-sub">Sign contractors in once their risk assessment and method statement are checked, their public liability insurance is in date and they’ve been inducted, and out when they leave, so there’s always a list of who’s working here.</p>
        </div>
        @can('contractors.create')
            <div class="page-head-actions">
                <a href="{{ route('contractors.create') }}" class="btn btn-primary">Sign in a contractor</a>
            </div>
        @endcan
    </div>

    <div class="fire-status">
        <div class="card stat-card">
            <span class="muted">On site now</span>
            <strong>{{ $onSiteCount }} {{ Str::plural('person', $onSiteCount) }}</strong>
        </div>
        <div @class(['card', 'stat-card', 'is-bad' => $overstaying > 0])>
            <span class="muted">Past the time they said they’d leave</span>
            <strong>{{ $overstaying }}</strong>
        </div>
    </div>

    @can('contractors.edit')
        @php $requiredDocuments = \App\Support\ContractorDocuments::required(); @endphp
        <details class="card visitor-register" @if ($errors->has('documents*')) open @endif>
            <summary><x-icon name="shield" :size="16" /> Documents needed to sign in @if ($requiredDocuments)<span class="muted small">({{ count($requiredDocuments) }})</span>@endif</summary>
            <form method="POST" action="{{ route('contractors.documents') }}" class="settings-fields">
                @csrf
                @method('PUT')
                <p class="muted small">Nobody from a supplier can be signed in while any certificate ticked here has run out or isn’t on the supplier’s record. Contractors who aren’t from a supplier still need their insurance seen at reception.</p>
                @foreach (\App\Models\SupplierCertificate::TYPES as $type => $label)
                    <label class="check"><input type="checkbox" name="documents[]" value="{{ $type }}" @checked(in_array($type, $requiredDocuments, true))> {{ $label }}</label>
                @endforeach
                @error('documents.*') <p class="field-error">{{ $message }}</p> @enderror
                <div class="form-actions"><button type="submit" class="btn">Save</button></div>
            </form>
        </details>
    @endcan

    <nav class="tabs" aria-label="Contractors">
        @foreach (\App\Models\ContractorVisit::TABS as $key => $label)
            <a href="{{ route('contractors.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($visits->isEmpty())
        <div class="empty-state"><p><strong>{{ $tab === 'on_site' ? 'No contractors on site.' : 'No contractor visits here.' }}</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Contractor</th><th>Work</th><th>Looked after by</th><th>In</th><th>Out</th><th></th></tr></thead>
                <tbody>
                    @foreach ($visits as $visit)
                        @php $induction = $inductions->get($visit->inductionKeyForVisit()); @endphp
                        <tr>
                            <td>
                                <strong>{{ $visit->company }}</strong>
                                <div class="muted small">{{ $visit->contact_name }}@if ($visit->headcount > 1) + {{ $visit->headcount - 1 }}@endif @if ($visit->phone) · {{ $visit->phone }} @endif</div>
                                <div class="muted small">
                                    {{ $induction ? 'Inducted until '.$induction->expires_on->format('j M Y') : 'Inducted on arrival' }}
                                    @if ($visit->insured_until) · Insured until {{ $visit->insured_until->format('j M Y') }} @elseif ($visit->insurance_seen) · Insurance seen on arrival @endif
                                </div>
                            </td>
                            <td class="wide-cell">{{ $visit->work }} @if ($visit->building || $visit->location) <div class="muted small">{{ collect([$visit->building?->name, $visit->location])->filter()->implode(', ') }}</div> @endif</td>
                            <td>{{ $visit->host?->name ?? '—' }}</td>
                            <td class="nowrap">{{ $visit->signed_in_at->isToday() ? $visit->signed_in_at->format('H:i') : $visit->signed_in_at->format('j M H:i') }}</td>
                            <td class="nowrap">
                                @if ($visit->signed_out_at)
                                    {{ $visit->signed_out_at->isSameDay($visit->signed_in_at) ? $visit->signed_out_at->format('H:i') : $visit->signed_out_at->format('j M H:i') }}
                                @elseif ($visit->isOverstaying())
                                    <span class="due-badge is-overdue">Due out {{ $visit->expected_out_at->format('H:i') }}</span>
                                @elseif ($visit->expected_out_at)
                                    <span class="muted">Due {{ $visit->expected_out_at->format('H:i') }}</span>
                                @else
                                    <span class="pill pill-pass">On site</span>
                                @endif
                            </td>
                            <td class="nowrap">
                                @if (! $visit->signed_out_at)
                                    @can('contractors.create')
                                        <form method="POST" action="{{ route('contractors.sign-out', $visit) }}" class="inline-form">@csrf<button type="submit" class="btn btn-sm">Sign out</button></form>
                                    @endcan
                                @endif
                                @can('contractors.edit')
                                    <a href="{{ route('contractors.edit', $visit) }}" class="btn btn-sm">Edit</a>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $visits->links() }}
    @endif
@endsection
