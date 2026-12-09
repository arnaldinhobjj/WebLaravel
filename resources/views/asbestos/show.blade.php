@extends('layouts.app')

@section('title', $item->reference)

@section('content')
    <a href="{{ route('asbestos.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Asbestos</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $item->reference }} {{ $item->material }}</h2>
            <p class="page-sub">{{ $item->place() }} · {{ mb_strtolower(\App\Models\AsbestosItem::IDENTIFIED[$item->identified] ?? $item->identified) }} · @include('asbestos._risk') @include('asbestos._status')</p>
            @if ($item->action) <p><strong>Action:</strong> {{ $item->action }}</p> @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Inspections</h3>
            @if ($item->inspections->isEmpty())
                <p class="muted">Not inspected since it went on the register ({{ $item->created_at->format('j M Y') }}, found in {{ mb_strtolower(\App\Models\AsbestosItem::CONDITIONS[$item->condition] ?? $item->condition) }} condition).</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Date</th><th>Condition</th><th>By</th><th>Note</th></tr></thead>
                        <tbody>
                            @foreach ($item->inspections as $inspection)
                                <tr>
                                    <td class="nowrap">{{ $inspection->inspected_on->format('j M Y') }}</td>
                                    <td><span @class(['pill', 'pill-pass' => $inspection->condition === 'good', 'status-waiting' => $inspection->condition === 'fair', 'pill-fail' => in_array($inspection->condition, ['poor', 'damaged'], true)])>{{ \App\Models\AsbestosItem::CONDITIONS[$inspection->condition] ?? $inspection->condition }}</span></td>
                                    <td>{{ $inspection->inspected_by }}</td>
                                    <td>{{ $inspection->note ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('asbestos.edit')
            <aside class="ticket-sidebar">
                @if ($item->removed_on === null)
                    <form method="POST" action="{{ route('asbestos.inspections.store', $item) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Record an inspection</h3>
                        <label class="field">
                            <span>Date</span>
                            <input type="date" name="inspected_on" required max="{{ today()->toDateString() }}" value="{{ old('inspected_on', today()->toDateString()) }}" @error('inspected_on', 'inspection') aria-invalid="true" @enderror>
                            @error('inspected_on', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Condition</span>
                            <select name="condition">
                                @foreach (\App\Models\AsbestosItem::CONDITIONS as $value => $label)
                                    <option value="{{ $value }}" @selected(old('condition', $item->currentCondition()) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Inspected by</span>
                            <input type="text" name="inspected_by" maxlength="120" required value="{{ old('inspected_by', $item->lastInspection?->inspected_by) }}" placeholder="Person or surveyor" @error('inspected_by', 'inspection') aria-invalid="true" @enderror>
                            @error('inspected_by', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Note <small class="muted">(needed if poor or damaged)</small></span>
                            <input type="text" name="note" maxlength="300" value="{{ old('note') }}" @error('note', 'inspection') aria-invalid="true" @enderror>
                            @error('note', 'inspection') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save inspection</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('asbestos.update', $item) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Details</h3>
                    @include('asbestos._fields')
                    <button type="submit" class="btn">Save</button>
                </form>
                <form method="POST" action="{{ route('asbestos.remove', $item) }}" class="card">
                    @csrf
                    @if ($item->removed_on === null)
                        <h3 class="sub-title">Removed?</h3>
                        <label class="field">
                            <span>Removed on <small class="muted">(by a licensed contractor)</small></span>
                            <input type="date" name="removed_on" required max="{{ today()->toDateString() }}" value="{{ old('removed_on', today()->toDateString()) }}" @error('removed_on', 'removal') aria-invalid="true" @enderror>
                            @error('removed_on', 'removal') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn">Mark as removed</button>
                    @else
                        <button type="submit" class="link-btn">Put back on the register</button>
                    @endif
                </form>
            </aside>
        @endcan
    </div>
@endsection
