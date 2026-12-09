@extends('layouts.app')

@section('title', 'Thanks')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Thanks <x-icon name="star" :size="26" class="title-icon" /></h2>
            <p class="page-sub">Say thank you to a colleague, for everyone to see. You’ve been thanked {{ $received }} {{ str('time')->plural($received) }}.</p>
        </div>
    </div>

    <div class="ticket-layout">
        <div>
            @can('thanks.create')
                <form method="POST" action="{{ route('thanks.store') }}" class="card">
                    @csrf
                    <div class="field-row field-row-2">
                        <label class="field">
                            <span>Thank</span>
                            <select name="to_id" required @error('to_id') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((string) old('to_id') === (string) $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                            @error('to_id') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>For</span>
                            <select name="value" required>
                                @foreach (\App\Models\Thanks::VALUES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('value') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span>What they did</span>
                        <textarea name="message" rows="2" maxlength="300" required placeholder="e.g. Stayed late to get the Dunmore order out on time" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                        @error('message') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <button type="submit" class="btn btn-primary">Send thanks</button>
                </form>
            @endcan

            @forelse ($thanks as $item)
                <article class="card thanks-card" id="thanks-{{ $item->id }}">
                    <header class="handover-head">
                        <strong>{{ $item->sender?->name ?? 'A former colleague' }} → {{ $item->recipient->name }}</strong>
                        <span class="pill status-open">{{ $item->valueLabel() }}</span>
                    </header>
                    <p class="handover-body">{{ $item->message }}</p>
                    <div class="row-actions">
                        <small class="muted">{{ $item->created_at->format('j M Y') }}</small>
                        @if ($item->from_id === auth()->id() || auth()->user()->can('thanks.edit'))
                            <form method="POST" action="{{ route('thanks.destroy', $item) }}" data-confirm="Remove this thank-you?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link-btn danger small">Remove</button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <div class="empty-state">
                    <x-icon name="star" :size="28" />
                    <p><strong>No thank-yous yet. Be the first.</strong></p>
                </div>
            @endforelse
            {{ $thanks->links() }}
        </div>

        <aside class="ticket-sidebar">
            <div class="card">
                <h3 class="sub-title">Most thanked this month</h3>
                @if ($leaders->isEmpty())
                    <p class="muted">Nobody yet this month.</p>
                @else
                    <ol class="thanks-leaders">
                        @foreach ($leaders as $leader)
                            <li><span>{{ $leader->recipient?->name }}</span> <strong>{{ $leader->total }}</strong></li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </aside>
    </div>
@endsection
