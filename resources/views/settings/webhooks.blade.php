@extends('layouts.app')

@section('title', 'Webhooks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Webhooks</h2>
            <p class="page-sub">Tell another system when something happens here, such as a chat channel, a ticketing tool or an automation service. Fort Vale posts JSON to the address straight after the event, signed with the webhook’s secret.</p>
        </div>
    </div>

    @if ($retriesStuck)
        <p class="notice" role="status">Failed posts aren’t being tried again. Fort Vale’s scheduler may not be running on the server: it needs <code>php artisan schedule:run</code> every minute.</p>
    @endif

    @if (session('webhook_secret'))
        <p class="notice" role="status">Webhook “{{ session('webhook_secret')['name'] }}” added. Its signing secret is shown only now: <code class="token-reveal">{{ session('webhook_secret')['secret'] }}</code></p>
    @endif

    <form method="POST" action="{{ route('webhooks.store') }}" class="card narrow-form">
        @csrf
        <h3 class="sub-title">Add a webhook</h3>
        <div class="field-row field-row-2">
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Safety channel" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Address</span>
                <input type="url" name="url" maxlength="500" required value="{{ old('url') }}" placeholder="https://" @error('url') aria-invalid="true" @enderror>
                @error('url') <p class="field-error">{{ $message }}</p> @enderror
            </label>
        </div>
        <fieldset class="field">
            <legend>Post when</legend>
            @foreach (\App\Models\Webhook::EVENTS as $event => $label)
                <label class="check"><input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, old('events', []), true))> {{ $label }} <code class="muted small">{{ $event }}</code></label>
            @endforeach
            @error('events') <p class="field-error">{{ $message }}</p> @enderror
        </fieldset>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Add webhook</button></div>
    </form>

    @foreach ($webhooks as $webhook)
        <section class="card webhook-card">
            <div class="webhook-head">
                <div>
                    <strong>{{ $webhook->name }}</strong> <span class="muted">· {{ $webhook->host() }}</span>
                    @unless ($webhook->active) <span class="pill pill-fail">Off</span> @endunless
                </div>
                <div class="form-actions">
                    <form method="POST" action="{{ route('webhooks.test', $webhook) }}">@csrf<button type="submit" class="btn btn-sm">Send a test</button></form>
                    <form method="POST" action="{{ route('webhooks.destroy', $webhook) }}" data-confirm="Remove {{ $webhook->name }}? Nothing more is sent to it.">@csrf @method('DELETE')<button type="submit" class="link-btn danger">Remove</button></form>
                </div>
            </div>
            <p class="muted small">
                @if ($webhook->last_sent_at)
                    Last sent {{ $webhook->last_sent_at->diffForHumans() }}:
                    {{ $webhook->last_error ?? 'delivered ('.$webhook->last_status.')' }}
                    @if ($webhook->failures >= \App\Models\Webhook::MAX_FAILURES) It was switched off after {{ $webhook->failures }} failures in a row. @endif
                @else
                    Nothing sent yet.
                @endif
                @if ($webhook->retries_count > 0)
                    {{ $webhook->retries_count }} {{ Str::plural('post', $webhook->retries_count) }} waiting to be tried again{{ $webhook->active ? '' : ' if you turn it back on within '.\App\Models\WebhookRetry::KEEP_DAYS.' days' }}.
                @endif
            </p>
            <form method="POST" action="{{ route('webhooks.update', $webhook) }}" class="webhook-events">
                @csrf
                @method('PUT')
                @foreach (\App\Models\Webhook::EVENTS as $event => $label)
                    <label class="check"><input type="checkbox" name="events[]" value="{{ $event }}" @checked(in_array($event, $webhook->events, true))> {{ $label }}</label>
                @endforeach
                <label class="check"><input type="checkbox" name="active" value="1" @checked($webhook->active)> On</label>
                <button type="submit" class="btn btn-sm">Save</button>
            </form>
        </section>
    @endforeach

    <h3 class="sub-title">What’s sent</h3>
    <div class="card api-docs">
        <p>A POST with a JSON body, and headers <code>X-FortVale-Event</code> (the event) and <code>X-FortVale-Signature</code>: <code>sha256=</code> followed by the HMAC-SHA256 of the body, keyed with the secret. Check it before trusting the post. A post that doesn’t get through is tried again {{ count(\App\Models\WebhookRetry::WAIT_MINUTES) }} more times, after 5 minutes, 30 minutes, 2 hours, 6 hours and a day, with the same body and <code>id</code>, so ignore an <code>id</code> you already have. A webhook whose first posts fail {{ \App\Models\Webhook::MAX_FAILURES }} times in a row is switched off; its waiting posts are kept for {{ \App\Models\WebhookRetry::KEEP_DAYS }} days and sent if you turn it back on.</p>
        <pre><code>{"id": "…", "event": "incident.reported", "sent_at": "2026-12-16T09:30:00+00:00",
 "data": {"id": 42, "title": "Slip in the yard", "type": "near_miss", "severity": "low", "status": "open", "url": "…"}}</code></pre>
    </div>
@endsection
