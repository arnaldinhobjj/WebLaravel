@extends('layouts.app')

@section('title', 'Recycle bin')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Recycle bin</h2>
            <p class="page-sub">Records deleted anywhere in Fort Vale in the last {{ \App\Models\DeletedRecord::KEEP_DAYS }} days. Putting one back also brings back what was deleted with it, such as its lines, checks or notes. Files have their own trash, and tokens, secrets and confidential reports aren’t kept here.</p>
        </div>
    </div>

    @error('restore') <p class="notice notice-warning" role="alert">{{ $message }}</p> @enderror

    <form method="GET" action="{{ route('recycle-bin.index') }}" class="filters">
        <label class="field-inline directory-search">
            <span class="sr-only">Search deleted records</span>
            <x-icon name="search" :size="16" />
            <input type="search" name="q" value="{{ $term }}" placeholder="Name or title" autocomplete="off">
        </label>
        <label class="field-inline">
            <span class="sr-only">Kind of record</span>
            <select name="type">
                <option value="">Everything</option>
                @foreach ($types as $model => $label)
                    <option value="{{ $model }}" @selected($type === $model)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="btn">Search</button>
    </form>

    @if ($records->isEmpty())
        <div class="empty-state"><p><strong>Nothing in the recycle bin.</strong></p></div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Record</th><th>Kind</th><th>Deleted</th><th></th></tr></thead>
                <tbody>
                    @foreach ($records as $record)
                        <tr id="deleted-{{ $record->id }}">
                            <td>
                                <strong>{{ $record->label }}</strong>
                                @unless ($record->is_complete)
                                    <div class="muted small">Only the record itself can come back: too much was deleted with it.</div>
                                @endunless
                            </td>
                            <td>{{ $record->typeLabel() }}</td>
                            <td class="nowrap">
                                {{ $record->created_at->format('j M Y, H:i') }}
                                <div class="muted small">{{ $record->deletedBy?->name ?? 'Automatically' }}</div>
                            </td>
                            <td class="row-actions">
                                <form method="POST" action="{{ route('recycle-bin.restore', $record) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-sm">Put back</button>
                                </form>
                                <form method="POST" action="{{ route('recycle-bin.destroy', $record) }}" data-confirm="Delete “{{ $record->label }}” for good? It can’t be put back after this." data-hold-confirm="press and hold to delete for good">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="link-btn danger small">Delete for good</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $records->links() }}
    @endif
@endsection
