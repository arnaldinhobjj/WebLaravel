<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>Report a near miss · Fort Vale</title>
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#f7f8fa" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0e13" media="(prefers-color-scheme: dark)">
    <link rel="stylesheet" href="{{ asset('css/fortvale.css') }}?v={{ filemtime(public_path('css/fortvale.css')) }}">
</head>
<body class="login-page">
<main class="card login-card public-report">
    <div class="login-brand">
        <span class="brand-mark"><x-icon name="logo" :size="20" /></span>
        <h1>Report a near miss</h1>
    </div>

    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
        <p><a href="{{ route('report.show', $token) }}">Report something else</a></p>
    @else
        <p class="muted small">At {{ $point->name }}. Your name isn’t asked for or recorded.</p>
        <form method="POST" action="{{ route('report.submit', $token) }}" class="login-form" enctype="multipart/form-data">
            @csrf
            <div class="sr-only" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <label class="field">
                <span>What kind of thing?</span>
                <select name="type" required>
                    @foreach (\App\Models\IncidentReportPoint::TYPES as $type)
                        <option value="{{ $type }}" @selected(old('type', 'near_miss') === $type)>{{ \App\Models\Incident::TYPES[$type] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="field">
                <span>What happened, in a few words</span>
                <input type="text" name="title" maxlength="160" required value="{{ old('title') }}" placeholder="e.g. Pallet nearly fell off the top rack" @error('title') aria-invalid="true" @enderror>
                @error('title') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Details</span>
                <textarea name="description" rows="5" maxlength="5000" required placeholder="What you saw, and anything that would stop it happening again" @error('description') aria-invalid="true" @enderror>{{ old('description') }}</textarea>
                @error('description') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Exactly where <small>(optional)</small></span>
                <input type="text" name="where" maxlength="120" value="{{ old('where') }}" placeholder="e.g. Aisle 4">
            </label>
            <label class="field">
                <span>When</span>
                <input type="datetime-local" name="occurred_at" required value="{{ old('occurred_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->format('Y-m-d\TH:i') }}" @error('occurred_at') aria-invalid="true" @enderror>
                @error('occurred_at') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>A photo <small>(optional)</small></span>
                <input type="file" name="photo" accept="image/jpeg,image/png" aria-describedby="photo-help" @error('photo') aria-invalid="true" @enderror>
                <small id="photo-help" class="muted">JPEG or PNG, up to {{ \App\Http\Controllers\IncidentReportPointController::PHOTO_MAX_KB / 1024 }} MB. Where and when it was taken, the phone’s details and the file’s name are removed before it’s kept.</small>
                @error('photo') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <button type="submit" class="btn btn-primary">Send report</button>
        </form>
    @endif
</main>
</body>
</html>
