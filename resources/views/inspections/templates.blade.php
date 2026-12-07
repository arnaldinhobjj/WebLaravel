@extends('layouts.app')

@section('title', 'Checklists')

@section('content')
    <a href="{{ route('inspections.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Inspections</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Checklists</h2>
            <p class="page-sub">What each kind of inspection checks. Editing one only changes inspections started afterwards.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($templates->isEmpty())
                <p class="muted">No checklists yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Checklist</th><th class="num">Items</th><th class="num">Inspections</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($templates as $template)
                                <tr>
                                    <td><strong>{{ $template->name }}</strong>@if ($template->description)<br><span class="muted">{{ $template->description }}</span>@endif</td>
                                    <td class="num">{{ count($template->items) }}</td>
                                    <td class="num">{{ $template->inspections_count }}</td>
                                    <td class="nowrap">
                                        <a href="{{ route('inspections.templates.edit', $template) }}" class="link-btn small">Edit</a>
                                        <form method="POST" action="{{ route('inspections.templates.destroy', $template) }}" data-confirm="Remove the checklist “{{ $template->name }}”? Past inspections are kept." style="display:inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="link-btn danger small">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        <aside class="ticket-sidebar">
            <form method="POST" action="{{ route('inspections.templates.store') }}" class="card">
                @csrf
                <h3 class="sub-title">Add a checklist</h3>
                @include('inspections._template-fields')
                <button type="submit" class="btn btn-primary">Add checklist</button>
            </form>
        </aside>
    </div>
@endsection
