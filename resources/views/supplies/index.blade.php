@extends('layouts.app')

@section('title', 'Supplies')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Supplies <x-icon name="package" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Ask stores for stationery and consumables. You’ll be told in the bell when it’s ready to collect.</p>
        </div>
    </div>

    @if (count($tabs) > 1)
        <nav class="tabs" aria-label="Requests">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('supplies.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>
                    {{ $label }}
                    @if ($key === 'waiting' && $waitingCount) <span class="tab-count">{{ $waitingCount }}</span> @endif
                </a>
            @endforeach
        </nav>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($requests->isEmpty())
                <div class="empty-state"><p><strong>{{ $tab === 'waiting' ? 'Nothing waiting.' : 'No requests yet.' }}</strong></p></div>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Asked</th>@if ($tab !== 'mine')<th>By</th>@endif<th>What</th><th class="num">Qty</th>@if ($tab !== 'waiting')<th>Status</th>@endif<th></th></tr></thead>
                        <tbody>
                            @foreach ($requests as $supply)
                                <tr id="supply-{{ $supply->id }}">
                                    <td class="nowrap">{{ $supply->created_at->format('j M, H:i') }}</td>
                                    @if ($tab !== 'mine')<td class="nowrap">{{ $supply->user->name }}</td>@endif
                                    <td class="wide-cell">
                                        {{ $supply->item }}
                                        @if ($supply->note) <br><span class="muted small">{{ $supply->note }}</span> @endif
                                    </td>
                                    <td class="num">{{ $supply->quantity }}</td>
                                    @if ($tab !== 'waiting')
                                    <td>
                                        <span @class(['pill', 'status-waiting' => $supply->status === 'waiting', 'pill-pass' => $supply->status === 'fulfilled', 'pill-fail' => $supply->status === 'declined', 'status-closed' => $supply->status === 'cancelled'])>{{ $supply->statusLabel() }}</span>
                                        @if ($supply->handledBy) <br><span class="muted small">{{ $supply->handledBy->name }}, {{ $supply->handled_at->format('j M') }}</span> @endif
                                        @if ($supply->response) <br><span class="small">{{ $supply->response }}</span> @endif
                                    </td>
                                    @endif
                                    <td class="nowrap">
                                        <span class="row-actions">
                                        @if ($supply->status === 'waiting')
                                            @if ($canHandle && $tab === 'waiting')
                                                <form method="POST" action="{{ route('supplies.handle', $supply) }}">
                                                    @csrf
                                                    <input type="hidden" name="outcome" value="fulfilled">
                                                    <button type="submit" class="btn btn-sm btn-primary">Fulfilled</button>
                                                </form>
                                                <details class="action-done">
                                                    <summary class="link-btn small">Decline</summary>
                                                    <form method="POST" action="{{ route('supplies.handle', $supply) }}" class="action-done-form">
                                                        @csrf
                                                        <input type="hidden" name="outcome" value="declined">
                                                        <input type="text" name="response" maxlength="300" required placeholder="Why?" aria-label="Why it’s declined">
                                                        <button type="submit" class="btn btn-sm">Decline</button>
                                                    </form>
                                                </details>
                                            @elseif ($supply->user_id === auth()->id())
                                                <form method="POST" action="{{ route('supplies.cancel', $supply) }}">
                                                    @csrf
                                                    <button type="submit" class="link-btn small">Cancel</button>
                                                </form>
                                            @endif
                                        @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $requests->links() }}
            @endif
            @error('response') <p class="notice notice-warning">{{ $message }}</p> @enderror
        </div>

        @can('supplies.create')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('supplies.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Ask for something</h3>
                    <label class="field">
                        <span>What</span>
                        <input type="text" name="item" maxlength="120" required value="{{ old('item') }}" placeholder="e.g. A4 paper, black biros" @error('item') aria-invalid="true" @enderror>
                        @error('item') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>How many</span>
                        <input type="number" name="quantity" min="1" max="500" required value="{{ old('quantity', 1) }}" @error('quantity') aria-invalid="true" @enderror>
                        @error('quantity') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Note <small class="muted">(optional)</small></span>
                        <input type="text" name="note" maxlength="300" value="{{ old('note') }}" placeholder="e.g. For the gatehouse">
                    </label>
                    <button type="submit" class="btn btn-primary">Ask stores</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
