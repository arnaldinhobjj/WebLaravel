@extends('layouts.app')

@section('title', 'Email settings')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Email settings <x-icon name="settings" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Who Fort Vale’s emails come from, and who else hears about new tickets.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('email-settings.update') }}" class="narrow-form">
        @csrf
        @method('PUT')
        <fieldset class="card" @disabled(! $canEdit)>
            <h3 class="sub-title">Sender</h3>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Name</span>
                    <input type="text" name="from_name" value="{{ old('from_name', $sender->name) }}" required maxlength="80" @error('from_name') aria-invalid="true" @enderror>
                    @error('from_name') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Address</span>
                    <input type="email" name="from_address" value="{{ old('from_address', $sender->address) }}" required maxlength="255" @error('from_address') aria-invalid="true" @enderror>
                    @error('from_address') <p class="field-error">{{ $message }}</p> @enderror
                </label>
            </div>
            <p class="muted small">Your mail server may only accept some sender addresses. Locally every email lands in Mailpit (http://localhost:8025).</p>
        </fieldset>

        <fieldset class="card" @disabled(! $canEdit)>
            <h3 class="sub-title">Also email about new tickets</h3>
            <p class="muted small">Addresses that get the “New ticket” email for every ticket in a category, separated by commas.</p>
            <div class="field-row field-row-2">
                @foreach (\App\Models\Ticket::CATEGORIES as $category => $label)
                    <label class="field">
                        <span>{{ $label }}</span>
                        <input type="text" name="categories[{{ $category }}]" value="{{ old("categories.{$category}", implode(', ', $categoryRecipients[$category] ?? [])) }}" @error("categories.{$category}") aria-invalid="true" @enderror>
                        @error("categories.{$category}") <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                @endforeach
            </div>
        </fieldset>

        <fieldset class="card" @disabled(! $canEdit)>
            <h3 class="sub-title">Urgent alerts by chat and text</h3>
            <p class="muted small">Besides the bell and email, send these to a Teams or Slack channel and by text message. Only the person, place and a link are sent; incident details stay in Fort Vale.</p>
            <div class="check-list">
                @foreach (\App\Support\UrgentAlerts::EVENTS as $event => $label)
                    <label class="check">
                        <input type="checkbox" name="urgent_events[]" value="{{ $event }}" @checked(in_array($event, old('urgent_events', $urgent['events']), true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="field-row field-row-2">
                <label class="field">
                    <span>Channel webhook address</span>
                    <input type="url" name="urgent_url" placeholder="{{ $urgent['url'] ? 'Saved. Leave blank to keep it.' : 'https://…' }}" autocomplete="off" @error('urgent_url') aria-invalid="true" @enderror>
                    @error('urgent_url') <p class="field-error">{{ $message }}</p> @enderror
                </label>
                <label class="field">
                    <span>Channel type</span>
                    <select name="urgent_format">
                        @foreach (\App\Support\UrgentAlerts::FORMATS as $format => $label)
                            <option value="{{ $format }}" @selected(old('urgent_format', $urgent['format']) === $format)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            @if ($urgent['url'])
                <label class="check"><input type="checkbox" name="urgent_url_clear" value="1"> Stop sending to the saved channel</label>
            @endif
            <label class="field">
                <span>Mobile numbers to text</span>
                <input type="text" name="urgent_numbers" value="{{ old('urgent_numbers', implode(', ', $urgent['numbers'])) }}" placeholder="+447700900123, +447700900456" @error('urgent_numbers') aria-invalid="true" @enderror>
                @error('urgent_numbers') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            @unless ($smsReady)
                <p class="muted small">Texts are sent through Twilio once TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN and TWILIO_FROM are set on the server.</p>
            @endunless
        </fieldset>

        @if ($canEdit)
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save email settings</button></div>
        @endif
    </form>
@endsection
