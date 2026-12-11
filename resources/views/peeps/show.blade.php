@extends('layouts.app')

@section('title', 'Evacuation plan: '.$plan->user->name)

@section('content')
    <a href="{{ route('peeps.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Evacuation plans</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">Evacuation plan: {{ $plan->user->name }}</h2>
            <p class="page-sub">{{ $plan->place() }} · @include('peeps._status')</p>
            @if ($plan->status() === 'ended')
                <p class="field-error">This was a temporary plan. Remove it if they no longer need help, or review it to keep it.</p>
            @endif
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            <div class="card">
                <dl class="facts">
                    <div><dt>Needs help with</dt><dd>{{ $plan->needLabels() }}</dd></div>
                    @if ($plan->alert) <div><dt>How they know</dt><dd>{{ $plan->alert }}</dd></div> @endif
                    @if ($plan->equipment) <div><dt>Equipment</dt><dd>{{ $plan->equipment }}</dd></div> @endif
                    <div><dt>Buddies</dt><dd>{{ $plan->buddies->pluck('name')->implode(', ') ?: 'None named' }}</dd></div>
                    <div><dt>Last reviewed</dt><dd>{{ $plan->reviewed_on->format('j M Y') }}@if ($plan->author) by {{ $plan->author->name }}@endif</dd></div>
                    <div><dt>Agreed</dt><dd>{{ $plan->agreed_at ? $plan->agreed_at->format('j M Y') : 'Not yet' }}</dd></div>
                </dl>
            </div>
            <h3 class="sub-title">How they get out</h3>
            <div class="card prose">{!! nl2br(e($plan->route)) !!}</div>
            @if ($plan->user_id === auth()->id() && $plan->agreed_at === null)
                <form method="POST" action="{{ route('peeps.agree', $plan) }}" class="card">
                    @csrf
                    <input type="hidden" name="version" value="{{ $plan->agreementVersion() }}">
                    <p>Read your plan above. If it works for you, agree it. If not, tell whoever wrote it.</p>
                    <button type="submit" class="btn btn-primary">I agree this plan</button>
                </form>
            @endif
        </div>
        @can('peeps.edit')
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('peeps.update', $plan) }}" class="card">
                    @csrf
                    @method('PUT')
                    <h3 class="sub-title">Review</h3>
                    <p class="muted small">Saving counts as a review. {{ $plan->user->name }} will need to agree it again.</p>
                    @include('peeps._fields')
                    <button type="submit" class="btn">Save review</button>
                </form>
                <form method="POST" action="{{ route('peeps.destroy', $plan) }}" class="card" data-confirm="Remove {{ $plan->user->name }}’s plan? Only do this if they no longer need help to get out.">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="link-btn">Remove this plan</button>
                </form>
            </aside>
        @endcan
    </div>
@endsection
