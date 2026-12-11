@extends('layouts.app')

@section('title', 'Roll call')

@section('content')
    <a href="{{ route('roll-call.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Fire roll call</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ \App\Models\RollCall::KINDS[$rollCall->kind] }} roll call</h2>
            <p class="page-sub">
                Started {{ $rollCall->started_at->format('D j M Y, H:i') }} by {{ $rollCall->startedBy?->name ?? 'someone who has left' }}.
                @if ($rollCall->isOpen()) Running for {{ $rollCall->minutes() }} min. @else Finished after {{ $rollCall->minutes() }} min. @endif
            </p>
        </div>
        <a href="{{ route('roll-call.print', $rollCall) }}" class="btn"><x-icon name="printer" :size="16" /> Print</a>
    </div>

    @php $missingCount = $missing->flatten()->count(); @endphp
    <div class="fire-status">
        <div @class(['card', 'stat-card', 'is-bad' => $missingCount > 0])>
            <span class="muted">Not accounted for</span>
            <strong>{{ $missingCount }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Safe</span>
            <strong>{{ $safe->count() }}</strong>
        </div>
        <div class="card stat-card">
            <span class="muted">Not on site</span>
            <strong>{{ $absent->count() }}</strong>
        </div>
    </div>

    @if ($rollCall->notes)
        <div class="card policy-body"><p>{{ $rollCall->notes }}</p></div>
    @endif

    <section id="missing">
        <h3 class="sub-title">Not accounted for</h3>
        @if ($missingCount === 0)
            <div class="empty-state"><p><strong>Everyone is accounted for.</strong></p></div>
        @else
            @foreach (\App\Models\RollCallEntry::KINDS as $kind => $label)
                @if ($missing->has($kind))
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>{{ $label }} ({{ $missing[$kind]->count() }})</th><th></th></tr></thead>
                            <tbody>
                                @foreach ($missing[$kind] as $entry)
                                    <tr>
                                        <td class="wide-cell"><strong>{{ $entry->name }}</strong> @if ($entry->detail) <div class="muted small">{{ $entry->detail }}</div> @endif</td>
                                        <td class="nowrap">
                                            @if ($rollCall->isOpen())
                                                @can('roll_call.create')
                                                    <form method="POST" action="{{ route('roll-call.mark', [$rollCall, $entry]) }}" class="inline-form">@csrf<input type="hidden" name="status" value="safe"><button type="submit" class="btn btn-sm btn-primary">Safe</button></form>
                                                    <form method="POST" action="{{ route('roll-call.mark', [$rollCall, $entry]) }}" class="inline-form">@csrf<input type="hidden" name="status" value="absent"><button type="submit" class="btn btn-sm">Not on site</button></form>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endforeach
        @endif
    </section>

    @if ($rollCall->isOpen())
        @can('roll_call.create')
            <div class="field-row field-row-2">
                <form method="POST" action="{{ route('roll-call.add', $rollCall) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Someone not on the list</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="150" required value="{{ old('name') }}" @error('name', 'add') aria-invalid="true" @enderror>
                        @error('name', 'add') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Who they are <small class="muted">(optional)</small></span>
                        <input type="text" name="detail" maxlength="200" value="{{ old('detail') }}" placeholder="e.g. Delivery driver">
                    </label>
                    <button type="submit" class="btn btn-sm">Add as safe</button>
                </form>
                <form method="POST" action="{{ route('roll-call.finish', $rollCall) }}" class="card" @if ($missingCount > 0) data-confirm="{{ $missingCount }} still not accounted for. Finish anyway?" @endif>
                    @csrf
                    <h3 class="sub-title">Finish</h3>
                    <label class="field">
                        <span>Notes <small class="muted">(optional)</small></span>
                        <textarea name="notes" rows="3" maxlength="1000" placeholder="e.g. Fire door on stairwell B was propped open">{{ old('notes') }}</textarea>
                        @error('notes', 'finish') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn">Finish roll call</button>
                </form>
            </div>
        @endcan
    @endif

    <section id="safe">
        <h3 class="sub-title">Safe and not on site</h3>
        @if ($safe->isEmpty() && $absent->isEmpty())
            <div class="empty-state"><p><strong>Nobody ticked off yet.</strong></p></div>
        @else
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Name</th><th>Status</th><th>Ticked off</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($safe->concat($absent) as $entry)
                            <tr>
                                <td class="wide-cell">{{ $entry->name }} @if ($entry->detail) <div class="muted small">{{ $entry->detail }}</div> @endif</td>
                                <td><span @class(['pill', 'pill-pass' => $entry->status === 'safe', 'status-closed' => $entry->status === 'absent'])>{{ \App\Models\RollCallEntry::STATUSES[$entry->status] }}</span></td>
                                <td class="nowrap">{{ $entry->marked_at?->format('H:i') }} <span class="muted small">{{ $entry->markedBy?->name }}</span></td>
                                <td class="nowrap">
                                    @if ($rollCall->isOpen() && $entry->kind !== 'other')
                                        @can('roll_call.create')
                                            <form method="POST" action="{{ route('roll-call.mark', [$rollCall, $entry]) }}" class="inline-form">@csrf<button type="submit" class="link-btn small">Undo</button></form>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
