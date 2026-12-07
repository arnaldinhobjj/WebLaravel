@extends('layouts.app')

@section('title', "PPE · {$person->name}")

@section('content')
    @can('ppe.view')
        <a href="{{ route('ppe.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> PPE</a>
    @endcan

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $person->name }}</h2>
            <p class="page-sub">Protective equipment issued{{ $person->id === auth()->id() ? ' to you' : '' }}.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <h3 class="sub-title">Has now</h3>
            @if ($current->isEmpty())
                <p class="muted">Nothing issued.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Item</th><th>Issued</th><th>Replace by</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($current as $issue)
                                <tr>
                                    <td>{{ $issue->label() }}@if ($issue->note)<br><span class="muted">{{ $issue->note }}</span>@endif</td>
                                    <td class="nowrap">{{ $issue->issued_on->format('j M Y') }}</td>
                                    <td class="nowrap">@include('ppe._replace-by')</td>
                                    <td class="nowrap">@include('ppe._actions', ['backToPerson' => $person->id])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <h3 class="sub-title">History</h3>
            @if ($returned->isEmpty())
                <p class="muted">Nothing handed back yet.</p>
            @else
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Item</th><th>Issued</th><th>Handed back</th><th>Issued by</th></tr></thead>
                        <tbody>
                            @foreach ($returned as $issue)
                                <tr>
                                    <td>{{ $issue->label() }}</td>
                                    <td class="nowrap">{{ $issue->issued_on->format('j M Y') }}</td>
                                    <td class="nowrap">{{ $issue->returned_on->format('j M Y') }}</td>
                                    <td>{{ $issue->issuedBy?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @can('ppe.create')
            <aside class="ticket-sidebar">
                @include('ppe._issue-form', ['fixedPerson' => $person, 'backToPerson' => $person->id])
            </aside>
        @endcan
    </div>
@endsection
