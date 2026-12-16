@extends('layouts.app')

@section('title', $building->name)

@section('content')
    <a href="{{ route('buildings.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Buildings</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $building->label() }}</h2>
            <p class="page-sub">{{ $building->address ?? 'No address' }}</p>
        </div>
        <div class="page-head-actions">
            @can('work_orders.create')
                <a href="{{ route('work-orders.create', ['building' => $building->id]) }}" class="btn"><x-icon name="wrench" :size="16" /> New work order</a>
            @endcan
            @can('buildings.edit')
                <a href="{{ route('buildings.edit', $building) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @if ($tasks !== null)
                <h3 class="sub-title">Maintenance</h3>
                @if ($tasks->isEmpty())
                    <p class="muted">No maintenance tasks for this building.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Task</th><th>How often</th><th>Next</th><th>Assigned to</th></tr></thead>
                            <tbody>
                                @foreach ($tasks as $task)
                                    <tr>
                                        <td><a href="{{ route('maintenance.show', $task) }}">{{ $task->name }}</a></td>
                                        <td>{{ $task->intervalLabel() }}</td>
                                        <td>@include('maintenance._due')</td>
                                        <td>{{ $task->assignee?->name ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif

            @if ($workOrders !== null)
                <h3 class="sub-title">Open work orders</h3>
                @if ($workOrders->isEmpty())
                    <p class="muted">No open work orders.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Work order</th><th>Status</th><th>Due</th><th>Assigned to</th></tr></thead>
                            <tbody>
                                @foreach ($workOrders as $order)
                                    <tr>
                                        <td><a href="{{ route('work-orders.show', $order) }}">#{{ $order->id }} {{ $order->title }}</a></td>
                                        <td>@include('work-orders._status')</td>
                                        <td class="nowrap">@include('work-orders._due')</td>
                                        <td>{{ $order->assignee?->name ?? 'Nobody yet' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif

            @if ($incidents !== null)
                <h3 class="sub-title">Open incidents</h3>
                @if ($incidents->isEmpty())
                    <p class="muted">No open incidents you can see.</p>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Incident</th><th>Severity</th><th>When</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($incidents as $incident)
                                    <tr>
                                        <td><a href="{{ route('incidents.show', $incident) }}">#{{ $incident->id }} {{ $incident->title }}</a></td>
                                        <td>{{ $incident->severityLabel() }}</td>
                                        <td class="nowrap">{{ $incident->occurred_at->format('j M Y') }}</td>
                                        <td>{{ \App\Models\Incident::STATUSES[$incident->status] ?? $incident->status }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif

            @if ($safety !== [])
                <h3 class="sub-title" id="safety">Safety records</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Register</th><th>Items</th><th>Needs attention</th><th>Due soon</th></tr></thead>
                        <tbody>
                            @foreach ($safety as $register)
                                <tr>
                                    <td><a href="{{ $register['url'] }}">{{ $register['label'] }}</a></td>
                                    <td>{{ $register['total'] }}</td>
                                    <td>
                                        @forelse ($register['attention'] as $item)
                                            <div><a href="{{ $item['url'] }}">{{ $item['name'] }}</a> <span class="due-badge is-overdue">{{ $item['status'] }}</span></div>
                                        @empty
                                            <span class="muted">All in date</span>
                                        @endforelse
                                    </td>
                                    <td>@if ($register['soon'] > 0)<span class="due-badge">{{ $register['soon'] }}</span>@else<span class="muted">—</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <dl class="profile-facts">
                    <dt>Code</dt><dd>{{ $building->code ?? '—' }}</dd>
                    <dt>Floors</dt><dd>{{ $building->floors ?? '—' }}</dd>
                    <dt>Contact</dt>
                    <dd>
                        @if ($building->contact)
                            @can('directory.view')
                                <a href="{{ route('directory.show', $building->contact) }}">{{ $building->contact->name }}</a>
                            @else
                                {{ $building->contact->name }}
                            @endcan
                        @else
                            Nobody
                        @endif
                    </dd>
                </dl>
                @if ($building->notes)
                    <h3 class="sub-title">Notes</h3>
                    <div class="prose">{!! nl2br(e($building->notes)) !!}</div>
                @endif
            </div>
            @can('buildings.delete')
                <form method="POST" action="{{ route('buildings.destroy', $building) }}" data-confirm="Remove {{ $building->name }}? Its maintenance tasks and incidents stay, without a building.">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this building</button></p>
                </form>
            @endcan
            <x-custom-field-values area="buildings" :record="$building" />
        </aside>
    </div>
@endsection
