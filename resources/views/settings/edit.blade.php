@extends('layouts.app')

@section('title', 'Settings')

@push('head')
    <script src="{{ asset('js/passkeys.js') }}?v={{ filemtime(public_path('js/passkeys.js')) }}" defer></script>
@endpush

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Settings <x-icon name="settings" :size="24" class="title-icon" /></h2>
            <p class="page-sub">Your profile and how Fort Vale looks for you.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.update', $user) }}" class="settings-form">
        @csrf
        @method('PUT')

        <section class="card settings-section" aria-labelledby="profile-title">
            <div class="settings-intro">
                <h3 id="profile-title" class="sub-title">Profile</h3>
                <p class="muted">Shown on tickets, replies and in the profile menu.</p>
            </div>
            <div class="settings-fields">
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Name</span>
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="80" @error('name') aria-invalid="true" @enderror>
                        @error('name') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Job title</span>
                        <input type="text" name="job_title" value="{{ old('job_title', $user->job_title) }}" maxlength="80" @error('job_title') aria-invalid="true" @enderror>
                        @error('job_title') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
                <div class="field-row field-row-2">
                    <label class="field">
                        <span>Username</span>
                        <span class="input-prefix">
                            <span aria-hidden="true">/</span>
                            <input type="text" name="username" value="{{ old('username', $user->username) }}" required minlength="3" maxlength="30" autocapitalize="none" spellcheck="false" @error('username') aria-invalid="true" @enderror>
                        </span>
                        <small class="muted">Used in your page addresses, like /{{ $user->username }}/settings.</small>
                        @error('username') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Email</span>
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" @error('email') aria-invalid="true" @enderror>
                        @error('email') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                </div>
            </div>
        </section>

        <section class="card settings-section" aria-labelledby="appearance-title">
            <div class="settings-intro">
                <h3 id="appearance-title" class="sub-title">{{ __('Appearance') }}</h3>
                <p class="muted">{{ __('Saved to your profile, so it follows you to any computer.') }}</p>
            </div>
            <div class="settings-fields">
                <fieldset class="settings-fields theme-options">
                    <legend class="sr-only">Theme</legend>
                    @foreach (\App\Models\User::THEMES as $value => $label)
                        <label class="theme-option">
                            <input type="radio" name="theme" value="{{ $value }}" @checked(old('theme', $user->theme) === $value)>
                            <span class="theme-swatch theme-swatch-{{ $value }}" aria-hidden="true"></span>
                            <span>{{ __($label) }}</span>
                        </label>
                    @endforeach
                    @error('theme') <p class="field-error">{{ $message }}</p> @enderror
                </fieldset>
                <label class="field">
                    <span>{{ __('Language') }}</span>
                    <select name="locale">
                        @foreach (\App\Models\User::LOCALES as $value => $label)
                            <option value="{{ $value }}" lang="{{ $value }}" @selected(old('locale', $user->locale ?? 'en') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <small class="muted">{{ __('Changes the menus and page frame. Records and most forms stay in English for now.') }}</small>
                    @error('locale') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
        </section>

        <section class="card settings-section" aria-labelledby="email-prefs-title">
            <div class="settings-intro">
                <h3 id="email-prefs-title" class="sub-title">Email me when…</h3>
                <p class="muted">Sent to {{ $user->email }}. You never get an email about your own changes.</p>
            </div>
            <fieldset class="settings-fields check-list">
                <legend class="sr-only">Ticket emails</legend>
                <input type="hidden" name="email_preferences_shown" value="1">
                @foreach (\App\Models\User::EMAIL_PREFERENCES as $event => $label)
                    <label class="check">
                        <input type="checkbox" name="email_preferences[]" value="{{ $event }}" @checked(old('email_preferences_shown') ? in_array($event, old('email_preferences', []), true) : $user->wantsEmail($event))>
                        {{ $label }}
                    </label>
                @endforeach
            </fieldset>
            <fieldset class="settings-fields check-list">
                <legend>Bell by area</legend>
                <p class="muted small">Choose what each part of Fort Vale sends you. Lone working and fire roll call alerts always arrive.</p>
                <div class="bell-areas">
                    @foreach (\App\Support\BellAreas::all() as $area => $areaLabel)
                        <label for="bell-area-{{ $area }}">{{ $areaLabel }}</label>
                        <select id="bell-area-{{ $area }}" name="bell_areas[{{ $area }}]">
                            @foreach (\App\Support\BellAreas::CHOICES as $choice => $choiceLabel)
                                <option value="{{ $choice }}" @selected(old("bell_areas.{$area}", $user->bellChoiceFor($area)) === $choice)>{{ $choiceLabel }}</option>
                            @endforeach
                        </select>
                    @endforeach
                </div>
                @error('bell_areas.*') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
            <fieldset class="settings-fields check-list">
                <legend>Email me a summary of my bell</legend>
                <p class="muted small">Reminders and alerts in the bell, gathered into one email instead of checking the bell. Sent at 7:30.</p>
                @foreach (\App\Models\User::DIGEST_FREQUENCIES as $value => $label)
                    <label class="check">
                        <input type="radio" name="digest_frequency" value="{{ $value }}" @checked(old('digest_frequency', $user->digest_frequency ?? 'off') === $value)>
                        {{ $label }}
                    </label>
                @endforeach
                @error('digest_frequency') <p class="field-error">{{ $message }}</p> @enderror
            </fieldset>
        </section>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">Save settings</button>
        </div>
    </form>

    <form method="POST" action="{{ route('settings.password', $user) }}" class="card settings-section" aria-labelledby="password-title">
        @csrf
        @method('PUT')
        <div class="settings-intro">
            <h3 id="password-title" class="sub-title">Password</h3>
            <p class="muted">Used to sign in with {{ $user->email }}.</p>
        </div>
        <div class="settings-fields">
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Current password</span>
                    <input type="password" name="current_password" required autocomplete="current-password" @error('current_password', 'password') aria-invalid="true" @enderror>
                    @error('current_password', 'password') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <span></span>
                <label class="field">
                    <span>New password</span>
                    <input type="password" name="password" required minlength="8" autocomplete="new-password" @error('password', 'password') aria-invalid="true" @enderror>
                    @error('password', 'password') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>New password again</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password">
                </label>
            </div>
            <div><button type="submit" class="btn">Change password</button></div>
        </div>
    </form>

    <section class="card settings-section" aria-labelledby="away-title">
        <div class="settings-intro">
            <h3 id="away-title" class="sub-title">Out of office</h3>
            <p class="muted">While you’re away, a deputy decides your approvals: purchase orders, invoices, leave, permits, overtime, expenses and timesheets you can approve, and your team’s requests.</p>
        </div>
        <div class="settings-fields">
            @if ($user->deputy_id && $user->away_until?->gte(today()))
                <p><span class="pill">{{ $user->isAwayToday() ? 'Away now' : 'Planned' }}</span> {{ $user->deputy?->name }} decides your approvals from {{ $user->away_from->format('j M') }} to {{ $user->away_until->format('j M Y') }}.</p>
                <form method="POST" action="{{ route('settings.away', $user) }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="clear" value="1">
                    <button type="submit" class="btn">I’m back: stop handing over</button>
                </form>
            @else
                <form method="POST" action="{{ route('settings.away', $user) }}" class="field-row field-row-2">
                    @csrf
                    @method('PUT')
                    <label class="field">
                        <span>Away from</span>
                        <input type="date" name="away_from" value="{{ old('away_from', today()->toDateString()) }}" min="{{ today()->toDateString() }}" required @error('away_from', 'away') aria-invalid="true" @enderror>
                        @error('away_from', 'away') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Back after</span>
                        <input type="date" name="away_until" value="{{ old('away_until') }}" min="{{ today()->toDateString() }}" required @error('away_until', 'away') aria-invalid="true" @enderror>
                        @error('away_until', 'away') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>Deputy</span>
                        <select name="deputy_id" required @error('deputy_id', 'away') aria-invalid="true" @enderror>
                            <option value="">Choose someone</option>
                            @foreach ($colleagues as $colleague)
                                <option value="{{ $colleague->id }}" @selected((string) old('deputy_id') === (string) $colleague->id)>{{ $colleague->name }}</option>
                            @endforeach
                        </select>
                        @error('deputy_id', 'away') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div><button type="submit" class="btn">Hand over my approvals</button></div>
                </form>
            @endif
        </div>
    </section>

    <section class="card settings-section" aria-labelledby="two-factor-title">
        <div class="settings-intro">
            <h3 id="two-factor-title" class="sub-title">Two-step sign-in</h3>
            <p class="muted">After your password, Fort Vale asks for a code from an authenticator app on your phone, such as Microsoft Authenticator or Google Authenticator.</p>
        </div>
        <div class="settings-fields">
            @if (session('recovery_codes'))
                <div class="notice" role="status">
                    <p><strong>Your recovery codes.</strong> Each works once, if you lose your phone. Keep them somewhere safe: they won’t be shown again.</p>
                    <ul class="recovery-codes">
                        @foreach (session('recovery_codes') as $code)
                            <li><code>{{ $code }}</code></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($user->hasTwoFactor())
                <p><span class="pill">On</span> since {{ $user->two_factor_confirmed_at->format('j M Y') }}. {{ count($user->two_factor_recovery_codes ?? []) }} recovery codes left.</p>
                <form method="POST" action="{{ route('two-factor.recovery-codes', $user) }}" class="field-row field-row-2">
                    @csrf
                    <label class="field">
                        <span>Current password</span>
                        <input type="password" name="current_password" required autocomplete="current-password" @error('current_password', 'twoFactor') aria-invalid="true" @enderror>
                        @error('current_password', 'twoFactor') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div class="settings-row">
                        <button type="submit" class="btn">Make new recovery codes</button>
                        <button type="submit" class="btn btn-ghost-danger" formaction="{{ route('two-factor.destroy', $user) }}" name="_method" value="DELETE">Turn off</button>
                    </div>
                </form>
            @elseif (session(\App\Http\Controllers\TwoFactorController::SETUP_KEY))
                @php($setupSecret = session(\App\Http\Controllers\TwoFactorController::SETUP_KEY))
                <ol>
                    <li>In your authenticator app, add an account and scan the QR code, or enter this key by hand: <code class="two-factor-key">{{ trim(chunk_split($setupSecret, 4, ' ')) }}</code></li>
                    <li>Enter the 6-digit code the app shows.</li>
                </ol>
                <div class="two-factor-qr" role="img" aria-label="QR code for your authenticator app" data-uri="{{ $setupUri = \App\Support\Totp::provisioningUri($setupSecret, $user->email, config('app.name')) }}">{!! \App\Support\QrCode::svg($setupUri) !!}</div>
                <form method="POST" action="{{ route('two-factor.confirm', $user) }}" class="field-row field-row-2">
                    @csrf
                    <label class="field">
                        <span>Code from the app</span>
                        <input type="text" name="code" required inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" @error('code', 'twoFactor') aria-invalid="true" @enderror>
                        @error('code', 'twoFactor') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div><button type="submit" class="btn btn-primary">Turn on</button></div>
                </form>
            @else
                <form method="POST" action="{{ route('two-factor.start', $user) }}" class="field-row field-row-2">
                    @csrf
                    <label class="field">
                        <span>Current password</span>
                        <input type="password" name="current_password" required autocomplete="current-password" @error('current_password', 'twoFactor') aria-invalid="true" @enderror>
                        @error('current_password', 'twoFactor') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <div><button type="submit" class="btn">Set up two-step sign-in</button></div>
                </form>
            @endif
        </div>
    </section>

    <section class="card settings-section" aria-labelledby="passkeys-title">
        <div class="settings-intro">
            <h3 id="passkeys-title" class="sub-title">Passkeys</h3>
            <p class="muted">Sign in with your fingerprint, face or device PIN instead of a password. Passkeys can’t be phished.</p>
        </div>
        <div class="settings-fields">
            @if ($passkeys->isNotEmpty())
                <ul class="device-list">
                    @foreach ($passkeys as $passkey)
                        <li>
                            <strong>{{ $passkey->name }}</strong>
                            <span class="muted small">added {{ $passkey->created_at->format('j M Y') }} · {{ $passkey->last_used_at ? 'last used '.$passkey->last_used_at->diffForHumans() : 'not used yet' }}</span>
                            <form method="POST" action="{{ route('passkey.destroy', $passkey) }}" data-confirm="Remove the passkey “{{ $passkey->name }}”? You can still sign in with your password.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-ghost-danger">Remove</button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($passwordConfirmed)
                <form action="{{ route('passkey.store') }}" class="field-row field-row-2" data-passkey-register data-options-url="{{ route('passkey.registration-options') }}" data-confirm-url="{{ route('password.confirm') }}">
                    <label class="field">
                        <span>Name for this passkey</span>
                        <input type="text" name="name" required maxlength="60" placeholder="e.g. Work laptop">
                        <p class="field-error" data-passkey-error aria-live="polite"></p>
                    </label>
                    <div><button type="submit" class="btn">Add a passkey</button></div>
                </form>
            @else
                <p><a href="{{ route('password.confirm') }}" class="btn">Add a passkey</a></p>
            @endif
        </div>
    </section>

    <section class="card settings-section" aria-labelledby="devices-title">
        <div class="settings-intro">
            <h3 id="devices-title" class="sub-title">Where you’re signed in</h3>
            <p class="muted">If you see a device you don’t know, sign out everywhere else and change your password.</p>
        </div>
        <div class="settings-fields">
            @if ($devices->isNotEmpty())
                <ul class="device-list">
                    @foreach ($devices as $device)
                        <li>
                            <strong>{{ $device['device'] }}</strong>
                            @if ($device['is_current']) <span class="pill">This device</span> @endif
                            <span class="muted small">{{ $device['ip'] }} · active {{ $device['last_active']->diffForHumans() }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="POST" action="{{ route('devices.destroy-others', $user) }}" class="field-row field-row-2">
                @csrf
                @method('DELETE')
                <label class="field">
                    <span>Current password</span>
                    <input type="password" name="current_password" required autocomplete="current-password" @error('current_password', 'devices') aria-invalid="true" @enderror>
                    @error('current_password', 'devices') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <div><button type="submit" class="btn">Sign out everywhere else</button></div>
            </form>
        </div>
    </section>

    @can('api.connect')
        <section class="card settings-section" aria-labelledby="api-title">
            <div class="settings-intro">
                <h3 id="api-title" class="sub-title">API tokens</h3>
            </div>
            <div class="settings-fields settings-row">
                <p>Let your own scripts and tools read Fort Vale as you.</p>
                <a href="{{ route('api-tokens.index') }}" class="btn">API tokens</a>
            </div>
        </section>
    @endcan

    <section class="card settings-section" aria-labelledby="emergency-title">
        <div class="settings-intro">
            <h3 id="emergency-title" class="sub-title">Emergency contacts</h3>
        </div>
        <div class="settings-fields settings-row">
            <p>Who we should call if something happens to you at work.</p>
            <a href="{{ route('emergency-contacts.edit') }}" class="btn">Emergency contacts</a>
        </div>
    </section>

    <section class="card settings-section" aria-labelledby="home-title">
        <div class="settings-intro">
            <h3 id="home-title" class="sub-title">Home screen</h3>
            @can('actions-page')
                <p class="muted">Your own actions are managed on the <a href="{{ route('actions.index', $user) }}">actions page</a>.</p>
            @endcan
        </div>
        <div class="settings-fields settings-row">
            <p>Put favorites back to the defaults, clear action run times and bring back dismissed mentions.</p>
            <form method="POST" action="{{ route('settings.reset-home') }}">
                @csrf
                <button type="submit" class="btn"><x-icon name="rotate" :size="16" /> Reset home screen</button>
            </form>
        </div>
    </section>

    <section class="card settings-section" aria-labelledby="shortcuts-title">
        <div class="settings-intro">
            <h3 id="shortcuts-title" class="sub-title">Keyboard shortcuts</h3>
        </div>
        <dl class="settings-fields shortcuts">
            <div><dt><kbd>Ctrl</kbd> <kbd>K</kbd></dt><dd>Go to any page or record</dd></div>
            <div><dt><kbd>[</kbd></dt><dd>Show or hide the sidebar</dd></div>
            <div><dt><kbd>N</kbd></dt><dd>New ticket</dd></div>
            <div><dt><kbd>Esc</kbd></dt><dd>Close menus and dialogs, clear search</dd></div>
        </dl>
    </section>
@endsection
