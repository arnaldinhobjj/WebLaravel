@extends('layouts.app')

@section('title', 'Policies')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Policies</h2>
            <p class="page-sub">Company policies to read and confirm. When a policy changes you will be asked to confirm it again.</p>
        </div>
        @can('policies.create')
            <div class="page-head-actions">
                <a href="{{ route('policies.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New policy</a>
            </div>
        @endcan
    </div>

    @if ($policies->isEmpty())
        <div class="empty-state">
            <x-icon name="shield" :size="28" />
            <p><strong>No policies yet.</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead>
                    <tr>
                        <th>Policy</th><th>For</th><th class="num">Version</th><th>You</th>
                        @if ($canManage) <th>Confirmed</th> @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($policies as $policy)
                        <tr>
                            <td>
                                <a href="{{ route('policies.show', $policy) }}"><strong>{{ $policy->title }}</strong></a>
                                @if ($policy->summary) <br><span class="muted">{{ $policy->summary }}</span> @endif
                            </td>
                            <td>{{ $policy->tag?->name ?? 'Everyone' }}</td>
                            <td class="num">{{ $policy->version }}</td>
                            <td class="nowrap">
                                @if (! $forMe[$policy->id])
                                    <span class="muted">Not for you</span>
                                @elseif ($confirmedByMe[$policy->id])
                                    <span class="pill status-resolved">Confirmed {{ $confirmedByMe[$policy->id]->acknowledged_at->format('j M Y') }}</span>
                                @else
                                    <a href="{{ route('policies.show', $policy) }}" class="pill status-waiting">Read and confirm</a>
                                @endif
                            </td>
                            @if ($canManage)
                                @php $done = $progress[$policy->id]; $total = $done['confirmed']->count() + $done['waiting']->count(); @endphp
                                <td class="nowrap">
                                    <span class="rate-bar" aria-hidden="true"><span style="width: {{ $total > 0 ? round($done['confirmed']->count() / $total * 100) : 0 }}%"></span></span>
                                    {{ $done['confirmed']->count() }} of {{ $total }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
