@extends('layouts.app')

@section('title', 'CCTV request')

@section('content')
    <a href="{{ route('cctv.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> CCTV requests</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $cctv->cameras }}</h2>
            <p class="page-sub">{{ $cctv->footage_from->format('l j F Y, H:i') }} to {{ $cctv->footage_to->format($cctv->footage_to->isSameDay($cctv->footage_from) ? 'H:i' : 'l j F Y, H:i') }}</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="facts">
                    <div><dt>Status</dt><dd><span @class(['pill', 'pill-pass' => $cctv->status === 'approved', 'pill-fail' => $cctv->status === 'refused', 'status-closed' => $cctv->status === 'closed'])>{{ $cctv->statusLabel() }}</span></dd></div>
                    <div><dt>Why</dt><dd>{{ $cctv->reasonLabel() }}</dd></div>
                    @if ($cctv->requester_name) <div><dt>Who is asking</dt><dd>{{ $cctv->requester_name }}</dd></div> @endif
                    <div><dt>Asked by</dt><dd>{{ $cctv->requestedBy?->name ?? 'Someone who has left' }}, {{ $cctv->created_at->format('j M Y H:i') }}</dd></div>
                    @if ($cctv->decided_at)
                        <div><dt>Decided</dt><dd>{{ $cctv->decidedBy?->name ?? 'Someone who has left' }}, {{ $cctv->decided_at->format('j M Y') }}</dd></div>
                    @endif
                    @if ($cctv->decision_note) <div><dt>Note</dt><dd>{{ $cctv->decision_note }}</dd></div> @endif
                    @if ($cctv->released_at)
                        <div><dt>Released to</dt><dd>{{ $cctv->released_to }} · {{ \App\Models\CctvRequest::METHODS[$cctv->release_method] ?? $cctv->release_method }}, {{ $cctv->released_at->format('j M Y') }}</dd></div>
                    @endif
                    @if ($cctv->keep_until)
                        <div><dt>Copy kept until</dt><dd>{{ $cctv->keep_until->format('j M Y') }} @if ($cctv->isKeptTooLong()) <span class="due-badge is-overdue">Overdue for deletion</span> @endif</dd></div>
                    @endif
                    @if ($cctv->copy_deleted_at && $cctv->release_method !== 'viewed')
                        <div><dt>Copy deleted</dt><dd>{{ $cctv->copy_deleted_at->format('j M Y') }}</dd></div>
                    @endif
                </dl>
            </div>
            <div class="card policy-body">
                @foreach (preg_split('/\R{2,}/', $cctv->details) as $paragraph)
                    <p>{{ $paragraph }}</p>
                @endforeach
            </div>
        </div>

        <aside class="ticket-sidebar">
            @can('cctv.manage')
                @if ($cctv->status === 'pending')
                    <form method="POST" action="{{ route('cctv.decide', $cctv) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Decide</h3>
                        <fieldset class="field">
                            <legend>Decision</legend>
                            <label class="check"><input type="radio" name="decision" value="approved" @checked(old('decision', 'approved') === 'approved')> Approve</label>
                            <label class="check"><input type="radio" name="decision" value="refused" @checked(old('decision') === 'refused')> Refuse</label>
                        </fieldset>
                        <label class="field">
                            <span>Note <small class="muted">(needed when refusing)</small></span>
                            <textarea name="decision_note" rows="2" maxlength="500" @error('decision_note', 'decision') aria-invalid="true" @enderror>{{ old('decision_note') }}</textarea>
                            @error('decision_note', 'decision') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save decision</button>
                    </form>
                @elseif ($cctv->status === 'approved')
                    <form method="POST" action="{{ route('cctv.release', $cctv) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Release the footage</h3>
                        <label class="field">
                            <span>Given to</span>
                            <input type="text" name="released_to" maxlength="120" required value="{{ old('released_to', $cctv->requester_name) }}" @error('released_to', 'release') aria-invalid="true" @enderror>
                            @error('released_to', 'release') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>How</span>
                            <select name="release_method">
                                @foreach (\App\Models\CctvRequest::METHODS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('release_method', 'usb') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('release_method', 'release') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Keep our copy until <small class="muted">(not needed if only viewed)</small></span>
                            <input type="date" name="keep_until" min="{{ today()->addDay()->toDateString() }}" value="{{ old('keep_until', today()->addDays(\App\Models\CctvRequest::KEEP_DAYS)->toDateString()) }}" @error('keep_until', 'release') aria-invalid="true" @enderror>
                            @error('keep_until', 'release') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Record release</button>
                    </form>
                @elseif ($cctv->status === 'released')
                    <form method="POST" action="{{ route('cctv.delete-copy', $cctv) }}" class="card" data-confirm="Record that our copy of this footage has been deleted?">
                        @csrf
                        <h3 class="sub-title">Our copy</h3>
                        <p class="muted">Delete it once it’s no longer needed, then record that here.</p>
                        <button type="submit" class="btn">Copy deleted</button>
                    </form>
                @endif
            @endcan
        </aside>
    </div>
@endsection
