@extends('layouts.app')

@section('title', 'Warehouses')

@section('content')
    <a href="{{ route('stock.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Stock</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Warehouses <x-icon name="building" :size="26" class="title-icon" /></h2>
            <p class="page-sub">The places stock is kept: store rooms, depots, vans.</p>
        </div>
    </div>

    @if ($warehouses->isEmpty())
        <div class="empty-state">
            <x-icon name="building" :size="28" />
            <p><strong>No warehouses yet.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Warehouse</th><th>Code</th><th>Location</th><th class="num">Items</th><th class="num">Units</th>@can('stock.edit')<th></th>@endcan</tr></thead>
                <tbody>
                    @foreach ($warehouses as $warehouse)
                        @php $bag = $errors->getBag('warehouse'.$warehouse->id); @endphp
                        <tr>
                            <td><a href="{{ route('stock.index', ['warehouse' => $warehouse->id]) }}"><strong>{{ $warehouse->name }}</strong></a></td>
                            <td>{{ $warehouse->code }}</td>
                            <td>{{ $warehouse->location ?? '—' }}</td>
                            <td class="num">{{ $warehouse->items_count }}</td>
                            <td class="num">{{ (int) $warehouse->units }}</td>
                            @can('stock.edit')
                                <td>
                                    <details class="inline-edit" @if ($bag->any()) open @endif>
                                        <summary class="link-btn">Edit</summary>
                                        <form method="POST" action="{{ route('stock.warehouses.update', $warehouse) }}">
                                            @csrf
                                            @method('PUT')
                                            <label class="field"><span>Name</span><input type="text" name="name" maxlength="80" required value="{{ $bag->any() ? old('name') : $warehouse->name }}"></label>
                                            @if ($bag->has('name')) <p class="field-error">{{ $bag->first('name') }}</p> @endif
                                            <label class="field"><span>Code</span><input type="text" name="code" maxlength="12" required value="{{ $bag->any() ? old('code') : $warehouse->code }}"></label>
                                            @if ($bag->has('code')) <p class="field-error">{{ $bag->first('code') }}</p> @endif
                                            <label class="field"><span>Location</span><input type="text" name="location" maxlength="200" value="{{ $bag->any() ? old('location') : $warehouse->location }}"></label>
                                            <input type="hidden" name="notes" value="{{ $warehouse->notes }}">
                                            <button type="submit" class="btn btn-primary">Save</button>
                                        </form>
                                        @can('stock.delete')
                                            <form method="POST" action="{{ route('stock.warehouses.destroy', $warehouse) }}" data-confirm="Remove {{ $warehouse->name }}?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="link-btn danger">Remove</button>
                                            </form>
                                        @endcan
                                    </details>
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @can('stock.edit')
        <h3 class="sub-title">Add a warehouse</h3>
        <form method="POST" action="{{ route('stock.warehouses.store') }}" class="card narrow-form">
            @csrf
            <div class="field-row">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Main store" @error('name') aria-invalid="true" @enderror>
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Code</span>
                    <input type="text" name="code" maxlength="12" required value="{{ old('code') }}" placeholder="e.g. MAIN" @error('code') aria-invalid="true" @enderror>
                    @error('code') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Location <small>(optional)</small></span>
                    <input type="text" name="location" maxlength="200" value="{{ old('location') }}" placeholder="e.g. Building B, ground floor">
                    @error('location') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <div class="form-actions"><button type="submit" class="btn btn-primary">Add warehouse</button></div>
        </form>
    @endcan
@endsection
