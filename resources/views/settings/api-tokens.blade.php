@extends('layouts.app')

@section('title', 'API tokens')

@section('content')
    <a href="{{ route('settings.edit', auth()->user()) }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Settings</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">API tokens</h2>
            <p class="page-sub">A token lets your own scripts and tools read Fort Vale as you, with what you can see. Keep it secret like a password, and revoke it when you stop using it.</p>
        </div>
    </div>

    @if (session('new_api_token'))
        <p class="notice" role="status">Copy your new token now. It won’t be shown again: <code class="token-reveal">{{ session('new_api_token') }}</code></p>
    @endif

    <form method="POST" action="{{ route('api-tokens.store') }}" class="card narrow-form">
        @csrf
        <div class="field-row field-row-2">
            <label class="field">
                <span>What it’s for</span>
                <input type="text" name="name" maxlength="80" required value="{{ old('name') }}" placeholder="e.g. Power BI report" @error('name') aria-invalid="true" @enderror>
                @error('name') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <label class="field">
                <span>Works for</span>
                <select name="lifetime">
                    @foreach (\App\Models\ApiToken::LIFETIMES as $value => $label)
                        <option value="{{ $value }}" @selected(old('lifetime', '90') === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Make a token</button></div>
    </form>

    @if ($tokens->isNotEmpty())
        <div class="card table-scroll api-token-list">
            <table class="access-table">
                <thead><tr><th>Token</th><th>Made</th><th>Last used</th><th>Ends</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tokens as $token)
                        <tr>
                            <td>{{ $token->name }}</td>
                            <td class="nowrap">{{ $token->created_at->format('j M Y') }}</td>
                            <td class="nowrap">{{ $token->last_used_at?->diffForHumans() ?? 'Never' }}</td>
                            <td class="nowrap">
                                @if ($token->hasExpired()) <span class="pill pill-fail">Ended {{ $token->expires_on->format('j M Y') }}</span>
                                @else {{ $token->expires_on?->format('j M Y') ?? 'No end date' }} @endif
                            </td>
                            <td class="num">
                                <form method="POST" action="{{ route('api-tokens.destroy', $token) }}" data-confirm="Revoke “{{ $token->name }}”? Anything using it stops working.">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="link-btn danger">Revoke</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h3 class="sub-title">Using the API</h3>
    <div class="card api-docs">
        <p>Send the token in the <code>Authorization</code> header. Every answer is JSON. Lists come 25 to a page (<code>?per_page=</code> up to {{ \App\Http\Controllers\Api\V1\ApiController::MAX_PER_PAGE }}, <code>?page=</code> for the next), with <code>links</code> and <code>meta</code> saying where you are. You can make up to 120 requests a minute with each token.</p>
        <pre><code>curl -H "Authorization: Bearer fvp_…" {{ url('/api/v1/tickets') }}</code></pre>
        <table class="access-table">
            <thead><tr><th>Address</th><th>What you get</th><th>Needs</th></tr></thead>
            <tbody>
                <tr><td><code>GET /api/v1/me</code></td><td>You, and what you may do</td><td></td></tr>
                <tr><td><code>GET /api/v1/tickets</code>, <code>/tickets/{id}</code></td><td>Tickets you can see; <code>?status=open</code> to filter</td><td>Tickets</td></tr>
                <tr><td><code>GET /api/v1/incidents</code>, <code>/incidents/{id}</code></td><td>Incidents you can see; <code>?status=</code> to filter</td><td>Incidents</td></tr>
                <tr><td><code>GET /api/v1/equipment</code></td><td>Equipment by asset tag</td><td>Equipment</td></tr>
                <tr><td><code>GET /api/v1/people</code></td><td>The people directory</td><td>Directory</td></tr>
            </tbody>
        </table>
    </div>
@endsection
