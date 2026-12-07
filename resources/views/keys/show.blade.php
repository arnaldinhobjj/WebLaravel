@extends('layouts.app')

@section('title', $key->code)

@section('content')
    <a href="{{ route('keys.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Keys</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $key->code }} {{ $key->opens }}</h2>
            <p class="page-sub">{{ $key->available() }} of {{ $key->copies }} {{ str('copy')->plural($key->copies) }} in @if ($key->restricted) · <span class="pill pill-fail">Restricted</span>@endif</p>
        </div>
        <div class="page-head-actions">
            @can('keys.edit')
                <a href="{{ route('keys.edit', $key) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Out now</h3>
            @if ($key->out->isEmpty())
                <p class="muted">Every copy is in.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>With</th><th>Since</th><th>Back by</th><th>What for</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($key->out as $issue)
                                <tr>
                                    <td>{{ $issue->holder->name }}</td>
                                    <td class="nowrap">{{ $issue->created_at->format('j M Y') }}</td>
                                    <td class="nowrap">@if ($issue->due_back_on)<span @class(['due-badge', 'is-overdue' => $issue->isOverdue()])>{{ $issue->due_back_on->format('j M Y') }}</span>@else<span class="muted">—</span>@endif</td>
                                    <td>{{ $issue->purpose ?? '' }}</td>
                                    <td class="nowrap">
                                        @can('keys.edit')
                                            <form method="POST" action="{{ route('keys.return', [$key, $issue]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm">Handed back</button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($history->isNotEmpty())
                <h3 class="sub-title">History</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Who</th><th>Out</th><th>Back</th><th>What for</th></tr></thead>
                        <tbody>
                            @foreach ($history as $issue)
                                <tr>
                                    <td>{{ $issue->holder->name }}</td>
                                    <td class="nowrap">{{ $issue->created_at->format('j M Y') }}<br><small class="muted">by {{ $issue->issuedBy?->name ?? 'someone' }}</small></td>
                                    <td class="nowrap">{{ $issue->returned_at->format('j M Y') }}<br><small class="muted">to {{ $issue->receivedBy?->name ?? 'someone' }}</small></td>
                                    <td>{{ $issue->purpose ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($key->notes)
                <h3 class="sub-title">Notes</h3>
                <div class="card prose">{!! nl2br(e($key->notes)) !!}</div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($people !== null)
                <form method="POST" action="{{ route('keys.issue', $key) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Give a copy out</h3>
                    @if ($key->restricted)
                        <p class="notice notice-warning">Restricted key: check a manager has agreed.</p>
                    @endif
                    <label class="field">
                        <span>To</span>
                        <select name="user_id" required @error('user_id') aria-invalid="true" @enderror>
                            <option value="">Choose…</option>
                            @foreach ($people as $person)
                                <option value="{{ $person->id }}" @selected((string) old('user_id') === (string) $person->id)>{{ $person->name }}</option>
                            @endforeach
                        </select>
                        @error('user_id') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Back by <small>(optional)</small></span>
                        <input type="date" name="due_back_on" value="{{ old('due_back_on', today()->toDateString()) }}" @error('due_back_on') aria-invalid="true" @enderror>
                        @error('due_back_on') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What for <small>(optional)</small></span>
                        <input type="text" name="purpose" maxlength="200" value="{{ old('purpose') }}" placeholder="e.g. Contractor working in the plant room">
                    </label>
                    <button type="submit" class="btn btn-primary">Give it out</button>
                </form>
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Where</dt><dd>@if ($key->building)@can('buildings.view')<a href="{{ route('buildings.show', $key->building) }}">{{ $key->building->label() }}</a>@else{{ $key->building->label() }}@endcan @else — @endif</dd>
                    <dt>Kept in</dt><dd>{{ $key->kept_in ?? '—' }}</dd>
                </dl>
            </div>
            @can('keys.delete')
                <form method="POST" action="{{ route('keys.destroy', $key) }}" data-confirm="Remove {{ $key->code }}?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this key</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
