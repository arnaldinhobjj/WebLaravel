@extends('layouts.app')

@section('title', 'Lockers')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Lockers <x-icon name="key" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Banks of lockers and who has each one. A person holds one locker at a time.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <form method="GET" action="{{ route('lockers.index') }}" class="filters">
                <label class="field-inline directory-search">
                    <span class="sr-only">Find someone’s locker</span>
                    <x-icon name="search" :size="16" />
                    <input type="search" name="q" value="{{ $term }}" placeholder="Find someone’s locker" autocomplete="off">
                </label>
            </form>

            @if ($found !== null)
                <div class="card">
                    @if ($found->isEmpty())
                        <p class="muted">Nobody called “{{ $term }}” has a locker.</p>
                    @else
                        <ul class="plain-list">
                            @foreach ($found as $locker)
                                <li><strong>{{ $locker->holder->name }}</strong>: <a href="{{ route('lockers.show', $locker->bank) }}#locker-{{ $locker->id }}">{{ $locker->label() }}</a> <span class="muted">· {{ $locker->bank->name }}, {{ $locker->bank->location }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            @if ($banks->isEmpty())
                <div class="empty-state">
                    <x-icon name="key" :size="28" />
                    <p><strong>No lockers yet.</strong></p>
                </div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Bank</th><th>Where</th><th class="num">Lockers</th><th class="num">In use</th><th class="num">Free</th></tr></thead>
                        <tbody>
                            @foreach ($banks as $bank)
                                <tr>
                                    <td><a href="{{ route('lockers.show', $bank) }}"><strong>{{ $bank->name }}</strong></a> <span class="muted small">{{ $bank->prefix }}-</span></td>
                                    <td>{{ $bank->location }}</td>
                                    <td class="num">{{ $bank->lockers_count }}</td>
                                    <td class="num">{{ $bank->held_count }}</td>
                                    <td class="num">
                                        @php $free = $bank->lockers_count - $bank->held_count - $bank->broken_count; @endphp
                                        <span @class(['pill', 'pill-fail' => $free === 0, 'pill-pass' => $free > 0])>{{ $free }}</span>
                                        @if ($bank->broken_count) <span class="muted small">{{ $bank->broken_count }} out of order</span> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('lockers.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('lockers.banks.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Add a bank of lockers</h3>
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Changing room B" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Where</span>
                        <input type="text" name="location" maxlength="120" required value="{{ old('location') }}" placeholder="e.g. Warehouse B, ground floor" @error('location') aria-invalid="true" @enderror>
                    </label>
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Prefix</span>
                            <input type="text" name="prefix" maxlength="6" required value="{{ old('prefix') }}" placeholder="e.g. B" @error('prefix') aria-invalid="true" @enderror>
                            @error('prefix') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>How many</span>
                            <input type="number" name="count" min="1" max="{{ \App\Models\LockerBank::MAX_LOCKERS }}" required value="{{ old('count', 20) }}" @error('count') aria-invalid="true" @enderror>
                            @error('count') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary">Add lockers</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
