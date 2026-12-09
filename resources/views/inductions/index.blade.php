@extends('layouts.app')

@section('title', 'Inductions')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Site inductions <x-icon name="key" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Everyone working on site, staff and contractors, needs the site safety induction. It lasts {{ \App\Models\SiteInduction::VALID_MONTHS }} months.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <nav class="tabs" aria-label="Inductions">
                @foreach (\App\Models\SiteInduction::FILTERS as $key => $label)
                    <a href="{{ route('inductions.index', array_filter(['filter' => $key === 'all' ? null : $key, 'q' => $search ?: null])) }}" @class(['tab', 'is-active' => $filter === $key]) @if ($filter === $key) aria-current="page" @endif>
                        {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('inductions.index') }}" class="filters">
                @if ($filter !== 'all') <input type="hidden" name="filter" value="{{ $filter }}"> @endif
                <label class="field-inline directory-search">
                    <span class="sr-only">Search inductions</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $search }}" placeholder="Name or company" autocomplete="off">
                </label>
            </form>

            @if ($inductions->isEmpty())
                <div class="empty-state">
                    <x-icon name="key" :size="28" />
                    <p><strong>{{ $search !== '' ? 'Nobody matches that search.' : 'No inductions here.' }}</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Who</th><th>Inducted</th><th>Valid until</th>@can('inductions.edit')<th></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($inductions as $induction)
                                <tr>
                                    <td class="wide-cell">
                                        <strong>{{ $induction->name() }}</strong>
                                        <br><small class="muted">{{ $induction->isContractor() ? 'Contractor · '.$induction->company : 'Staff' }}@if ($induction->note) · {{ $induction->note }}@endif</small>
                                    </td>
                                    <td class="nowrap">{{ $induction->inducted_on->format('j M Y') }}<br><small class="muted">{{ $induction->inductedBy?->name ?? '' }}</small></td>
                                    <td class="nowrap">
                                        {{ $induction->expires_on->format('j M Y') }}
                                        @if ($induction->isExpired())
                                            <span class="pill pill-fail">Expired</span>
                                        @elseif ($induction->isExpiringSoon())
                                            <span class="pill status-waiting">Soon</span>
                                        @endif
                                    </td>
                                    @can('inductions.edit')
                                        <td class="nowrap"><div class="row-actions">
                                            <form method="POST" action="{{ route('inductions.renew', $induction) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm">Renew</button>
                                            </form>
                                            <form method="POST" action="{{ route('inductions.destroy', $induction) }}" data-confirm="Remove the induction for {{ $induction->name() }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger small">Remove</button>
                                            </form>
                                        </div></td>
                                    @endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $inductions->links() }}
            @endif
        </div>

        @can('inductions.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('inductions.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Record an induction</h3>
                    <fieldset class="field plain-fieldset">
                        <legend>Who</legend>
                        <label class="check"><input type="radio" name="who" value="staff" @checked(old('who', 'staff') === 'staff')> <span>Member of staff</span></label>
                        <label class="check"><input type="radio" name="who" value="contractor" @checked(old('who') === 'contractor')> <span>Contractor</span></label>
                    </fieldset>
                    <label class="field">
                        <span>Member of staff</span>
                        <select name="user_id" @error('user_id') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Contractor’s name</span>
                        <input type="text" name="contractor_name" maxlength="80" value="{{ old('contractor_name') }}" @error('contractor_name') aria-invalid="true" @enderror>
                        @error('contractor_name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Company</span>
                        <input type="text" name="company" maxlength="80" value="{{ old('company') }}" @error('company') aria-invalid="true" @enderror>
                        @error('company') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Inducted on</span>
                        <input type="date" name="inducted_on" required max="{{ today()->toDateString() }}" value="{{ old('inducted_on', today()->toDateString()) }}" @error('inducted_on') aria-invalid="true" @enderror>
                        @error('inducted_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small class="muted">(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Includes working at height">
                    </label>
                    <button type="submit" class="btn btn-primary">Record induction</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
