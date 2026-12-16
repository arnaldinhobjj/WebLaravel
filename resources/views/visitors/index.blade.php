@extends('layouts.app')

@section('title', 'Visitors')

@php
    $canEdit = $me->can('visitors.edit');
    $canDelete = $me->can('visitors.delete');
    $isPaginated = $visitors instanceof \Illuminate\Contracts\Pagination\Paginator;
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Visitors <x-icon name="user" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who is expected, who is on site and who has left. Hosts get an email when their visitor signs in.</p>
        </div>
        <div class="page-head-actions">
            <a href="{{ route('visitors.export', array_filter(['view' => $view, 'q' => $term])) }}" class="btn" title="Download this list as a spreadsheet (CSV)"><x-icon name="download" :size="16" /> Export CSV</a>
        </div>
    </div>

    @can('visitors.edit')
        <details class="card visitor-register" @if (session('kiosk_link')) open @endif>
            <summary><x-icon name="key" :size="16" /> Reception tablet</summary>
            <div class="settings-fields">
                <p class="muted small">Visitors sign themselves in and out on a tablet at reception, and their host is told. The tablet needs no sign-in: its secret link is the key, so open it only on the tablet.</p>
                @if (session('kiosk_link'))
                    <p class="notice" role="status">Open this on the tablet now. It won’t be shown again: <code>{{ session('kiosk_link') }}</code></p>
                @endif
                <div class="form-actions">
                    <form method="POST" action="{{ route('visitors.kiosk.set-up') }}">
                        @csrf
                        <button type="submit" class="btn">{{ \App\Support\VisitorKiosk::isSetUp() ? 'Make a new link (the old one stops working)' : 'Set up a reception tablet' }}</button>
                    </form>
                    @if (\App\Support\VisitorKiosk::isSetUp())
                        <form method="POST" action="{{ route('visitors.kiosk.turn-off') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="link-btn danger">Turn the tablet off</button>
                        </form>
                    @endif
                </div>
                @php($agreement = \App\Support\VisitorAgreement::saved())
                <form method="POST" action="{{ route('visitors.kiosk.agreement') }}" class="visitor-agreement">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Site rules or NDA</h3>
                    <p class="muted small">Visitors tick to agree before they can sign in on the tablet, and the log shows which version they agreed to. Leave the text empty and they aren’t asked.@if ($agreement['version'] > 0) This is version {{ $agreement['version'] }}.@endif</p>
                    <label class="field">
                        <span>Title</span>
                        <input type="text" name="agreement_title" maxlength="80" value="{{ old('agreement_title', $agreement['title']) }}" placeholder="Site rules">
                    </label>
                    <label class="field">
                        <span>What visitors agree to</span>
                        <textarea name="agreement_text" rows="5" maxlength="{{ \App\Support\VisitorAgreement::MAX_TEXT }}" placeholder="e.g. Wear your badge at all times. Stay with your host. Photos only with permission.">{{ old('agreement_text', $agreement['text']) }}</textarea>
                        @error('agreement_text') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn">Save rules</button>
                </form>
            </div>
        </details>
    @endcan

    @can('visitors.create')
        <details class="card visitor-register" @if ($errors->any()) open @endif>
            <summary><x-icon name="plus" :size="16" /> Register a visitor</summary>
            <form method="POST" action="{{ route('visitors.store') }}" class="visitor-form">
                @csrf
                @include('visitors._fields', ['visitor' => null])
                <div class="form-actions">
                    <label class="check"><input type="checkbox" name="send_invite" value="1" @checked(old('send_invite', true))> Email them a pass with a QR code</label>
                    <label class="check"><input type="checkbox" name="arrived_now" value="1" @checked(old('arrived_now'))> They’re here now: sign them in</label>
                    <button type="submit" class="btn btn-primary">Register</button>
                </div>
            </form>
        </details>
    @endcan

    <nav class="tabs" aria-label="Visits">
        @foreach (\App\Models\Visitor::VIEWS as $key => $label)
            <a href="{{ route('visitors.index', array_filter(['view' => $key === 'today' ? null : $key, 'q' => $term])) }}"
               @class(['tab', 'is-active' => $view === $key]) @if ($view === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('visitors.index') }}" class="filters">
        @if ($view !== 'today')
            <input type="hidden" name="view" value="{{ $view }}">
        @endif
        <label class="field-inline directory-search">
            <span class="sr-only">Search visits</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name, company, badge, purpose or pass code" autocomplete="off">
        </label>
        <button type="submit" class="btn">Search</button>
    </form>

    @if ($visitors->isEmpty())
        <div class="empty-state">
            <x-icon name="user" :size="28" />
            <p><strong>{{ $term !== '' ? 'No visits match your search.' : match ($view) { 'today' => 'No visitors today yet.', 'on_site' => 'Nobody is signed in.', 'expected' => 'Nobody is expected.', default => 'No visits yet.' } }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table visitor-table">
                <thead><tr><th>Visitor</th><th>Host</th><th>Purpose</th><th>Badge</th><th>Status</th><th><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($visitors as $visitor)
                        <tr>
                            <td><strong>{{ $visitor->name }}</strong>@if ($visitor->company)<br><span class="muted small">{{ $visitor->company }}</span>@endif</td>
                            <td>
                                @if ($visitor->host)
                                    <a href="{{ route('directory.show', $visitor->host) }}">{{ $visitor->host->name }}</a>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                            <td>{{ $visitor->purpose ?? '—' }}</td>
                            <td>{{ $visitor->badge ?? '—' }}</td>
                            <td>@include('visitors._status')</td>
                            <td><div class="visitor-actions">
                                @if ($canEdit && $visitor->isExpected())
                                    <form method="POST" action="{{ route('visitors.sign-in', $visitor) }}" class="visitor-sign-in">
                                        @csrf
                                        <label class="sr-only" for="badge-{{ $visitor->id }}">Badge for {{ $visitor->name }}</label>
                                        <input id="badge-{{ $visitor->id }}" type="text" name="badge" maxlength="50" placeholder="Badge" value="{{ $visitor->badge }}">
                                        <button type="submit" class="btn btn-primary btn-sm">Sign in</button>
                                    </form>
                                @elseif ($canEdit && $visitor->isOnSite())
                                    <form method="POST" action="{{ route('visitors.sign-out', $visitor) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm">Sign out</button>
                                    </form>
                                @endif
                                @if ($canEdit && $visitor->isExpected() && $visitor->email)
                                    <form method="POST" action="{{ route('visitors.invite', $visitor) }}">
                                        @csrf
                                        <button type="submit" class="link-btn small" title="{{ $visitor->invited_at ? 'Pass emailed '.$visitor->invited_at->format('j M H:i') : 'Email them a pass with a QR code' }}">{{ $visitor->invited_at ? 'Resend pass' : 'Email pass' }}</button>
                                    </form>
                                @endif
                                @if ($canEdit)
                                    <a href="{{ route('visitors.edit', $visitor) }}" class="link-btn small">Edit</a>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('visitors.destroy', $visitor) }}" data-confirm="Delete {{ $visitor->name }}’s visit from the log?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="link-btn danger small">Delete</button>
                                    </form>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($isPaginated)
            {{ $visitors->links() }}
        @endif
    @endif
@endsection
