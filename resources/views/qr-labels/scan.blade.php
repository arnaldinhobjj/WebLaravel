@extends('layouts.app')

@section('title', $name)

@section('content')
    <section class="card narrow-form scan-card">
        <p class="muted small">{{ $register }}</p>
        <h2 class="section-title">{{ $name }}</h2>
        <div class="scan-actions">
            @if ($reportUrl)
                <a href="{{ $reportUrl }}" class="btn btn-primary">Report a fault</a>
            @endif
            @if ($openUrl)
                <a href="{{ $openUrl }}" class="btn">Open the record</a>
            @endif
        </div>
        @if (! $reportUrl && ! $openUrl)
            <p class="muted">You can’t report faults or see this register. Tell your manager what’s wrong.</p>
        @endif
    </section>
@endsection
