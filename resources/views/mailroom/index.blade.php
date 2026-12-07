@extends('layouts.app')

@section('title', 'Mailroom')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Mailroom <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Parcels and letters that arrive for people. Logging one sends them a notification; anything waiting more than {{ \App\Models\Parcel::COLLECT_WITHIN_DAYS }} days is flagged.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <nav class="tabs" aria-label="Mailroom">
                @foreach (\App\Models\Parcel::TABS as $key => $label)
                    <a href="{{ route('mailroom.index', array_filter(['tab' => $key === 'waiting' ? null : $key, 'q' => $term])) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                        {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('mailroom.index') }}" class="filters">
                @if ($tab !== 'waiting') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
                <label class="field-inline directory-search">
                    <span class="sr-only">Search</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $term }}" placeholder="Person, sender or tracking number" autocomplete="off">
                </label>
            </form>

            @if ($parcels->isEmpty())
                <div class="empty-state">
                    <x-icon name="package" :size="28" />
                    <p><strong>{{ $tab === 'waiting' ? 'Nothing waiting to be collected.' : 'Nothing here.' }}</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>For</th><th>What</th><th>Shelf</th><th>Arrived</th>@if ($tab === 'collected')<th>Collected</th>@endif<th></th></tr></thead>
                        <tbody>
                            @foreach ($parcels as $parcel)
                                <tr>
                                    <td class="nowrap"><strong>{{ $parcel->recipient?->name ?? '—' }}</strong></td>
                                    <td>
                                        {{ $parcel->label() }}
                                        @if ($parcel->tracking) <span class="muted small">· {{ $parcel->tracking }}</span> @endif
                                        @if ($parcel->note) <br><span class="muted small">{{ $parcel->note }}</span> @endif
                                    </td>
                                    <td class="nowrap">{{ $parcel->shelf ?? '—' }}</td>
                                    <td class="nowrap">
                                        {{ $parcel->received_at->format('D j M, H:i') }}
                                        @if ($parcel->isOverdue()) <span class="pill pill-fail">{{ (int) $parcel->received_at->diffInDays(now()) }} days</span> @endif
                                    </td>
                                    @if ($tab === 'collected')
                                        <td class="nowrap">{{ $parcel->collected_at->format('D j M, H:i') }} <span class="muted small">by {{ $parcel->collected_by }}</span></td>
                                    @endif
                                    <td class="nowrap">
                                        <span class="row-actions">
                                            @if ($parcel->collected_at === null)
                                                @can('mailroom.edit')
                                                    <details class="action-done">
                                                        <summary class="btn btn-sm btn-primary">Hand over</summary>
                                                        <form method="POST" action="{{ route('mailroom.collect', $parcel) }}" class="action-done-form">
                                                            @csrf
                                                            <label class="field">
                                                                <span>Collected by</span>
                                                                <input type="text" name="collected_by" maxlength="120" value="{{ $parcel->recipient?->name }}">
                                                            </label>
                                                            <button type="submit" class="btn btn-sm btn-primary">Collected</button>
                                                        </form>
                                                    </details>
                                                @endcan
                                            @endif
                                            @can('mailroom.edit')
                                                <form method="POST" action="{{ route('mailroom.destroy', $parcel) }}" data-confirm="Remove this {{ strtolower($parcel->sizeLabel()) }} from the log?">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="link-btn danger small">Remove</button>
                                                </form>
                                            @endcan
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $parcels->links() }}
            @endif
        </div>

        @can('mailroom.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('mailroom.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Log a delivery</h3>
                    <label class="field">
                        <span>For</span>
                        <select name="user_id" required @error('user_id') aria-invalid="true" @enderror>
                            <option value="">Choose a person…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((int) old('user_id') === $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Size</span>
                            <select name="size" required>
                                @foreach (\App\Models\Parcel::SIZES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('size', 'small') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Shelf <small>(optional)</small></span>
                            <input type="text" name="shelf" maxlength="40" value="{{ old('shelf') }}" placeholder="e.g. B2">
                        </label>
                    </div>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Carrier <small>(optional)</small></span>
                            <input type="text" name="carrier" maxlength="60" value="{{ old('carrier') }}" placeholder="e.g. DPD">
                        </label>
                        <label class="field">
                            <span>From <small>(optional)</small></span>
                            <input type="text" name="sender" maxlength="120" value="{{ old('sender') }}" placeholder="e.g. Screwfix">
                        </label>
                    </div>
                    <label class="field">
                        <span>Tracking number <small>(optional)</small></span>
                        <input type="text" name="tracking" maxlength="80" value="{{ old('tracking') }}">
                    </label>
                    <label class="field">
                        <span>Note <small>(optional)</small></span>
                        <input type="text" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. Box is damaged">
                    </label>
                    <button type="submit" class="btn btn-primary">Log and notify</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
