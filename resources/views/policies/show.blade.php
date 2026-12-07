@extends('layouts.app')

@section('title', $policy->title)

@section('content')
    <a href="{{ route('policies.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Policies</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $policy->title }}</h2>
            <p class="page-sub">
                Version {{ $shown?->version ?? $policy->version }}
                · {{ $policy->audienceLabel() }}
                @if ($policy->owner) · Owner: {{ $policy->owner->name }} @endif
            </p>
        </div>
        @if ($canManage)
            <div class="page-head-actions">
                <a href="{{ route('policies.edit', $policy) }}" class="btn">Edit</a>
                @can('policies.delete')
                    <form method="POST" action="{{ route('policies.destroy', $policy) }}" data-confirm="Remove “{{ $policy->title }}” and everyone’s confirmations?">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-ghost-danger">Remove</button>
                    </form>
                @endcan
            </div>
        @endif
    </div>

    <div class="ticket-layout">
        <div>
            @if ($shown)
                <div class="notice notice-warning">
                    This is version {{ $shown->version }}, from {{ $shown->published_at->format('j M Y') }}. <a href="{{ route('policies.show', $policy) }}">Read the current version ({{ $policy->version }})</a>.
                </div>
            @elseif ($isForMe && ! $confirmation && $earlier)
                <div class="notice notice-warning">
                    @php $whatChanged = rtrim((string) $policy->versions->first()?->changes, '. '); @endphp
                    You confirmed version {{ $earlier->version }} on {{ $earlier->acknowledged_at->format('j M Y') }}. It has changed since{{ $whatChanged ? ': '.$whatChanged : '' }}. Please read it again.
                </div>
            @endif

            <article class="card policy-body">
                @foreach (preg_split('/\R{2,}/', trim($shown?->body ?? $policy->body)) as $paragraph)
                    <p>{!! nl2br(e($paragraph)) !!}</p>
                @endforeach
            </article>

            @if (! $shown && $isForMe)
                @if ($confirmation)
                    <p class="policy-confirmed"><x-icon name="check" :size="18" /> You confirmed version {{ $policy->version }} on {{ $confirmation->acknowledged_at->format('j M Y, H:i') }}.</p>
                @else
                    <form method="POST" action="{{ route('policies.confirm', $policy) }}" class="card policy-confirm">
                        @csrf
                        <input type="hidden" name="version" value="{{ $policy->version }}">
                        <label class="checkbox-row">
                            <input type="checkbox" required>
                            <span>I have read and understood “{{ $policy->title }}”, version {{ $policy->version }}.</span>
                        </label>
                        <button type="submit" class="btn btn-primary"><x-icon name="check" :size="16" /> Confirm</button>
                    </form>
                @endif
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($progress)
                <div class="card">
                    <h3 class="sub-title">Version {{ $policy->version }}: {{ $progress['confirmed']->count() }} of {{ $progress['confirmed']->count() + $progress['waiting']->count() }} confirmed</h3>
                    @if ($progress['waiting']->isNotEmpty())
                        <p class="muted small">Not confirmed yet</p>
                        <ul class="plain-list">
                            @foreach ($progress['waiting'] as $person) <li>{{ $person->name }}</li> @endforeach
                        </ul>
                    @else
                        <p class="muted">Everyone has confirmed it.</p>
                    @endif
                    @if ($progress['confirmed']->isNotEmpty())
                        <details>
                            <summary class="link-btn small">Who has confirmed</summary>
                            <ul class="plain-list">
                                @foreach ($progress['confirmed'] as $person)
                                    <li>{{ $person->name }} <span class="muted">· {{ \Illuminate\Support\Carbon::parse($progress['at'][$person->id])->format('j M Y') }}</span></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
            @endif

            <div class="card">
                <h3 class="sub-title">Versions</h3>
                <ul class="plain-list">
                    @foreach ($policy->versions as $version)
                        <li>
                            @if ($version->version === ($shown?->version ?? $policy->version))
                                <strong>Version {{ $version->version }}</strong>
                            @else
                                <a href="{{ route('policies.show', [$policy, 'version' => $version->version === $policy->version ? null : $version->version]) }}">Version {{ $version->version }}</a>
                            @endif
                            <span class="muted">· {{ $version->published_at->format('j M Y') }}</span>
                            @if ($version->changes) <br><span class="muted small">{{ $version->changes }}</span> @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </aside>
    </div>
@endsection
