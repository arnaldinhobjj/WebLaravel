@extends('layouts.app')

@section('title', 'Risks')

@php
    $link = fn (array $changes) => route('risks.index', array_filter(array_merge(['tab' => $tab === 'open' ? null : $tab, 'category' => $category, 'cell' => $cell ? implode('x', $cell) : null], $changes), fn ($v) => $v !== null && $v !== ''));
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Risks <x-icon name="shield" :size="26" class="title-icon" /></h2>
            <p class="page-sub">
                The risk register, worst first. Score = likelihood × impact.
                @if ($counts['review'] > 0) <strong class="text-danger">{{ $counts['review'] }} due for review.</strong>@endif
            </p>
        </div>
        <div class="page-head-actions">
            @can('risks.create')
                <a href="{{ route('risks.create') }}" class="btn btn-primary"><x-icon name="plus" :size="16" /> New risk</a>
            @endcan
        </div>
    </div>

    <div class="risk-top">
        <div class="card risk-grid-card">
            <table class="risk-grid" aria-label="Open risks by likelihood and impact">
                <tbody>
                    @foreach (array_reverse(\App\Models\Risk::LIKELIHOODS, true) as $likelihood => $likelihoodLabel)
                        <tr>
                            <th scope="row">{{ $likelihoodLabel }}</th>
                            @foreach (\App\Models\Risk::IMPACTS as $impact => $impactLabel)
                                @php $count = $grid["{$likelihood}x{$impact}"] ?? 0; $selected = $cell === [$likelihood, $impact]; @endphp
                                <td class="risk-{{ \App\Models\Risk::levelFor($likelihood * $impact) }} @if ($selected) is-selected @endif">
                                    @if ($count > 0)
                                        <a href="{{ $link(['cell' => $selected ? null : "{$likelihood}x{$impact}", 'tab' => null]) }}" title="{{ $likelihoodLabel }} × {{ $impactLabel }}">{{ $count }}</a>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td></td>@foreach (\App\Models\Risk::IMPACTS as $impactLabel)<th scope="col">{{ $impactLabel }}</th>@endforeach</tr>
                </tfoot>
            </table>
            <p class="muted small risk-grid-axes">↑ Likelihood · Impact →</p>
        </div>
    </div>

    <nav class="tabs" aria-label="Risks">
        @foreach (\App\Models\Risk::TABS as $key => $label)
            <a href="{{ $link(['tab' => $key === 'open' ? null : $key, 'cell' => null]) }}" @class(['tab', 'is-active' => $tab === $key && $cell === null]) @if ($tab === $key) aria-current="page" @endif>
                {{ $label }} <span class="tab-count">{{ $counts[$key] }}</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route('risks.index') }}" class="filters" data-auto-submit>
        @if ($tab !== 'open') <input type="hidden" name="tab" value="{{ $tab }}"> @endif
        <label class="field-inline">
            <span>Category</span>
            <select name="category">
                <option value="">Any</option>
                @foreach (\App\Models\Risk::CATEGORIES as $key => $label)
                    <option value="{{ $key }}" @selected($category === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        @if ($cell)
            <a href="{{ $link(['cell' => null]) }}" class="btn">{{ \App\Models\Risk::LIKELIHOODS[$cell[0]] }} × {{ \App\Models\Risk::IMPACTS[$cell[1]] }} <x-icon name="x" :size="14" /></a>
        @endif
        <noscript><button type="submit" class="btn">Filter</button></noscript>
    </form>

    @if ($risks->isEmpty())
        <div class="empty-state">
            <x-icon name="shield" :size="28" />
            <p><strong>{{ $tab === 'review' ? 'No reviews are due.' : 'No risks here.' }}</strong></p>
        </div>
    @else
        <div class="card table-scroll">
            <table class="access-table">
                <thead><tr><th>Risk</th><th>Category</th><th>Score</th><th>Owner</th><th>Review</th></tr></thead>
                <tbody>
                    @foreach ($risks as $risk)
                        <tr>
                            <td><a href="{{ route('risks.show', $risk) }}"><strong>{{ $risk->title }}</strong></a></td>
                            <td>{{ $risk->categoryLabel() }}</td>
                            <td class="nowrap">@include('risks._score', ['likelihood' => $risk->likelihood, 'impact' => $risk->impact])</td>
                            <td>{{ $risk->owner?->name ?? '—' }}</td>
                            <td class="nowrap">
                                @if ($risk->review_on && $risk->status === 'open')
                                    <span @class(['due-badge', 'is-overdue' => $risk->isReviewDue()])>{{ $risk->review_on->format('j M Y') }}</span>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
