@extends('layouts.app')

@section('title', $outage->service.' outage')

@section('content')
    <a href="{{ route('outages.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Service outages</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $outage->service }}</h2>
            <p class="page-sub">
                @if ($outage->status === 'resolved') <span class="pill status-closed">Working again</span>
                @elseif ($outage->status === 'dismissed') <span class="pill status-closed">Not an outage</span>
                @else <span @class(['pill', 'pill-fail' => $outage->impact === 'down', 'status-waiting' => $outage->impact === 'degraded'])>{{ $outage->impactLabel() }}</span>
                @endif
                {{ $outage->summary }}
            </p>
        </div>
    </div>

    @php($manages = $outage->isOpen() && auth()->user()->can('outages.manage'))
    <div @class(['ticket-layout' => $manages])>
        <div>
            <dl class="facts card">
                <dt>Started</dt><dd>{{ $outage->started_at->format('j M Y H:i') }}</dd>
                @if ($outage->status === 'resolved')
                    <dt>Back</dt><dd>{{ $outage->resolved_at->format('j M Y H:i') }} ({{ \App\Models\ServiceOutage::durationLabel($outage->minutesBetween()) }})</dd>
                    <dt>Cause</dt><dd>{!! nl2br(e($outage->cause)) !!}</dd>
                @elseif ($outage->status === 'dismissed')
                    <dt>Closed</dt><dd>{{ $outage->resolved_at->format('j M Y H:i') }}</dd>
                    <dt>Why it wasn’t an outage</dt><dd>{!! nl2br(e($outage->cause)) !!}</dd>
                @else
                    <dt>So far</dt><dd>{{ \App\Models\ServiceOutage::durationLabel($outage->minutesBetween()) }}</dd>
                @endif
                <dt>Reported by</dt><dd>{{ $outage->reportedBy?->name ?? '—' }}</dd>
            </dl>

            <h3 class="sub-title">Updates</h3>
            @if ($updates->isEmpty())
                <p class="muted">No updates yet.</p>
            @else
                <ol class="timeline">
                    @foreach ($updates as $update)
                        <li class="timeline-item is-comment">
                            <div class="card comment">
                                <div class="comment-head">
                                    <span class="avatar-initials avatar-sm">{{ $update->postedBy?->initials() ?? '?' }}</span>
                                    <strong>{{ $update->postedBy?->name ?? 'IT' }}</strong>
                                    <time class="muted" datetime="{{ $update->created_at->toIso8601String() }}">{{ $update->created_at->format('j M Y, H:i') }}</time>
                                </div>
                                <div class="prose">{!! nl2br(e($update->body)) !!}</div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        @if ($manages)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('outages.update', $outage) }}" class="card">
                    @csrf
                    <h3 class="sub-title">Post an update</h3>
                    <label class="field">
                        <span>What’s happening</span>
                        <textarea name="body" rows="3" required maxlength="1000" @error('body', 'update') aria-invalid="true" @enderror>{{ old('body') }}</textarea>
                        @error('body', 'update') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <fieldset class="field">
                        <legend>How bad now</legend>
                        @foreach (\App\Models\ServiceOutage::IMPACTS as $key => $label)
                            <label class="check"><input type="radio" name="impact" value="{{ $key }}" @checked(old('impact', $outage->impact) === $key)> {{ $label }}</label>
                        @endforeach
                    </fieldset>
                    <button type="submit" class="btn btn-primary btn-sm">Post</button>
                </form>

                <details class="card action-done" @if ($errors->resolve->any()) open @endif>
                    <summary>It’s working again</summary>
                    <form method="POST" action="{{ route('outages.resolve', $outage) }}">
                        @csrf
                        <label class="field">
                            <span>Back since</span>
                            <input type="datetime-local" name="resolved_at" required value="{{ old('resolved_at', now()->format('Y-m-d\TH:i')) }}" @error('resolved_at', 'resolve') aria-invalid="true" @enderror>
                            @error('resolved_at', 'resolve') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Cause and fix</span>
                            <textarea name="cause" rows="3" required maxlength="1000" @error('cause', 'resolve') aria-invalid="true" @enderror>{{ old('cause') }}</textarea>
                            @error('cause', 'resolve') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Resolve</button>
                    </form>
                </details>

                <details class="card action-done" @if ($errors->dismiss->any()) open @endif>
                    <summary>Not an outage</summary>
                    <form method="POST" action="{{ route('outages.dismiss', $outage) }}">
                        @csrf
                        <label class="field">
                            <span>Why</span>
                            <textarea name="cause" rows="2" required maxlength="1000" @error('cause', 'dismiss') aria-invalid="true" @enderror>{{ $errors->dismiss->any() ? old('cause') : '' }}</textarea>
                            @error('cause', 'dismiss') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-sm">Close it</button>
                    </form>
                </details>
            </aside>
        @endif
    </div>
@endsection
