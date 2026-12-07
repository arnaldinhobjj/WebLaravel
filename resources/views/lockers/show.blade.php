@extends('layouts.app')

@section('title', $bank->name)

@section('content')
    <a href="{{ route('lockers.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Lockers</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $bank->name }}</h2>
            <p class="page-sub">{{ $bank->location }} · {{ $lockers->count() }} lockers, {{ $lockers->filter->isFree()->count() }} free</p>
        </div>
        @can('lockers.edit')
            @if ($lockers->whereNotNull('user_id')->isEmpty())
                <div class="page-head-actions">
                    <form method="POST" action="{{ route('lockers.banks.destroy', $bank) }}" data-confirm="Remove {{ $bank->name }} and all its lockers?">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-ghost-danger">Remove bank</button>
                    </form>
                </div>
            @endif
        @endcan
    </div>

    @error('user_id') <p class="notice notice-warning">{{ $message }}</p> @enderror
    @error('note') <p class="notice notice-warning">{{ $message }}</p> @enderror

    <div class="card table-scroll">
        <table class="access-table">
            <thead><tr><th>Locker</th><th>Holder</th><th>Since</th>@can('lockers.edit')<th></th>@endcan</tr></thead>
            <tbody>
                @foreach ($lockers as $locker)
                    <tr id="locker-{{ $locker->id }}">
                        <td class="nowrap"><strong>{{ $locker->label() }}</strong></td>
                        <td>
                            @if ($locker->holder)
                                {{ $locker->holder->name }}
                            @elseif ($locker->out_of_order)
                                <span class="pill pill-fail">Out of order</span> <span class="muted small">{{ $locker->note }}</span>
                            @else
                                <span class="muted">Free</span>
                            @endif
                        </td>
                        <td class="nowrap">{{ $locker->assigned_on?->format('j M Y') ?? '' }}</td>
                        @can('lockers.edit')
                            <td class="nowrap">
                                <span class="row-actions">
                                    @if ($locker->isFree())
                                        <details class="action-done">
                                            <summary class="btn btn-sm btn-primary">Give</summary>
                                            <form method="POST" action="{{ route('lockers.assign', $locker) }}" class="action-done-form">
                                                @csrf
                                                <label class="field">
                                                    <span>To</span>
                                                    <select name="user_id" required>
                                                        <option value="">Choose a person…</option>
                                                        @foreach ($people as $person)
                                                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </label>
                                                <button type="submit" class="btn btn-sm btn-primary">Give locker</button>
                                            </form>
                                        </details>
                                        <details class="action-done">
                                            <summary class="link-btn small">Out of order</summary>
                                            <form method="POST" action="{{ route('lockers.repair', $locker) }}" class="action-done-form">
                                                @csrf
                                                <label class="field">
                                                    <span>What is wrong</span>
                                                    <input type="text" name="note" maxlength="200" required placeholder="e.g. Door hinge broken">
                                                </label>
                                                <button type="submit" class="btn btn-sm">Mark out of order</button>
                                            </form>
                                        </details>
                                    @elseif ($locker->holder)
                                        <form method="POST" action="{{ route('lockers.release', $locker) }}" data-confirm="Has {{ $locker->holder->name }} handed back the key to {{ $locker->label() }}?">
                                            @csrf
                                            <button type="submit" class="link-btn small">Handed back</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('lockers.repair', $locker) }}">
                                            @csrf
                                            <button type="submit" class="link-btn small">Fixed</button>
                                        </form>
                                    @endif
                                </span>
                            </td>
                        @endcan
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
