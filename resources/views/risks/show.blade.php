@extends('layouts.app')

@section('title', $risk->title)

@section('content')
    <a href="{{ route('risks.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Risks</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $risk->title }}</h2>
            <p class="page-sub">
                {{ $risk->categoryLabel() }} · @include('risks._score', ['likelihood' => $risk->likelihood, 'impact' => $risk->impact])
                @if ($risk->status === 'closed') · <span class="pill status-closed">Closed {{ $risk->closed_at?->format('j M Y') }}</span> @endif
            </p>
        </div>
        <div class="page-head-actions">
            @can('risks.edit')
                <form method="POST" action="{{ route('risks.close', $risk) }}">
                    @csrf
                    <button type="submit" class="btn">{{ $risk->status === 'open' ? 'Close' : 'Reopen' }}</button>
                </form>
                <a href="{{ route('risks.edit', $risk) }}" class="btn">Edit</a>
            @endcan
        </div>
    </div>

    @if ($risk->isReviewDue())
        <p class="notice notice-warning">A review was due on {{ $risk->review_on->format('j M Y') }}.</p>
    @endif

    <div class="ticket-layout">
        <div>
            @if ($risk->description)
                <h3 class="sub-title">What could happen</h3>
                <div class="card prose">{!! nl2br(e($risk->description)) !!}</div>
            @endif
            <h3 class="sub-title">What we do about it</h3>
            <div class="card prose">{!! $risk->mitigation ? nl2br(e($risk->mitigation)) : '<span class="muted">Nothing recorded yet.</span>' !!}</div>

            @include('corrective-actions._section', ['actions' => $risk->correctiveActions, 'canManage' => $canManage, 'storeUrl' => route('risks.actions.store', $risk), 'people' => $people, 'me' => $me])

            <h3 class="sub-title">Reviews</h3>
            @if ($risk->reviews->isEmpty())
                <p class="muted">Not reviewed yet.</p>
            @else
                <ol class="timeline">
                    @foreach ($risk->reviews as $review)
                        <li class="timeline-item">
                            <p class="event">
                                <x-icon name="clock" :size="14" />
                                <span><strong>{{ $review->user?->name ?? 'Someone' }}</strong> scored it @include('risks._score', ['likelihood' => $review->likelihood, 'impact' => $review->impact]) {{ $review->note ? '— '.$review->note : '' }}</span>
                                <time class="muted" datetime="{{ $review->created_at->toIso8601String() }}">{{ $review->created_at->format('j M Y') }}</time>
                            </p>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        <aside class="ticket-sidebar">
            @if ($risk->status === 'open')
                @can('risks.edit')
                    <form method="POST" action="{{ route('risks.review', $risk) }}" class="card">
                        @csrf
                        <h3 class="sub-title">Review it</h3>
                        <label class="field">
                            <span>Likelihood</span>
                            <select name="likelihood">
                                @foreach (\App\Models\Risk::LIKELIHOODS as $value => $label)
                                    <option value="{{ $value }}" @selected((int) old('likelihood', $risk->likelihood) === $value)>{{ $value }} · {{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Impact</span>
                            <select name="impact">
                                @foreach (\App\Models\Risk::IMPACTS as $value => $label)
                                    <option value="{{ $value }}" @selected((int) old('impact', $risk->impact) === $value)>{{ $value }} · {{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">
                            <span>Note <small>(optional)</small></span>
                            <input type="text" name="note" maxlength="500" value="{{ old('note') }}" placeholder="What changed?">
                        </label>
                        <label class="field">
                            <span>Next review</span>
                            <input type="date" name="review_on" value="{{ old('review_on', today()->addMonths(3)->toDateString()) }}" @error('review_on') aria-invalid="true" @enderror>
                            @error('review_on') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save review</button>
                    </form>
                @endcan
            @endif
            <div class="card">
                <dl class="profile-facts">
                    <dt>Owner</dt><dd>{{ $risk->owner?->name ?? '—' }}</dd>
                    <dt>Likelihood</dt><dd>{{ $risk->likelihood }} · {{ \App\Models\Risk::LIKELIHOODS[$risk->likelihood] }}</dd>
                    <dt>Impact</dt><dd>{{ $risk->impact }} · {{ \App\Models\Risk::IMPACTS[$risk->impact] }}</dd>
                    <dt>Next review</dt><dd>{{ $risk->review_on?->format('j M Y') ?? '—' }}</dd>
                    <dt>Added</dt><dd>{{ $risk->created_at->format('j M Y') }}</dd>
                </dl>
            </div>
            @can('risks.delete')
                <form method="POST" action="{{ route('risks.destroy', $risk) }}" data-confirm="Remove this risk and its reviews?">
                    @csrf
                    @method('DELETE')
                    <p><button type="submit" class="link-btn danger">Remove this risk</button></p>
                </form>
            @endcan
        </aside>
    </div>
@endsection
