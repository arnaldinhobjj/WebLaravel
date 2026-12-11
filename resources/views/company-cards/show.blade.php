@extends('layouts.app')

@section('title', 'Card payment')

@section('content')
    <a href="{{ route('company-cards.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Company cards</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $line->amount() }} · {{ $line->merchant }}</h2>
            <p class="page-sub">
                {{ $line->spent_on->format('D j M Y') }} on {{ $line->card->label() }} ·
                <span @class(['pill', 'status-waiting' => $line->status === 'explained', 'pill-pass' => $line->status === 'approved', 'pill-fail' => $line->status === 'queried'])>{{ \App\Models\CardTransaction::STATUSES[$line->status] }}</span>
                @if ($line->isOverdue()) <span class="due-badge is-overdue">overdue</span> @endif
            </p>
        </div>
    </div>

    @php($me = auth()->user())
    @php($explains = $line->canBeExplainedBy($me))
    @php($decides = $line->canBeDecidedBy($me))
    <div @class(['ticket-layout' => $explains || $decides])>
        <div>
            <dl class="facts card">
                <dt>Card</dt><dd>{{ $line->card->label() }} · {{ $line->card->holder?->name }}</dd>
                <dt>For</dt><dd>{{ $line->purpose ?? 'Not explained yet' }}@if ($line->category) · {{ \App\Models\CardTransaction::categories()[$line->category] ?? $line->category }}@endif</dd>
                @if ($line->query_note) <dt>Finance asked</dt><dd>{{ $line->query_note }}</dd> @endif
                @if ($line->decided_at) <dt>{{ $line->status === 'approved' ? 'Approved' : 'Last decided' }}</dt><dd>{{ $line->decided_at->format('j M Y') }}@if ($line->decidedBy) by {{ $line->decidedBy->name }}@endif</dd> @endif
            </dl>
            <x-attachments type="card_transaction" :id="$line->id" :files="$receipts" title="Receipts" class="attachments-spaced" />
        </div>

        @if ($explains || $decides)
            <aside class="ticket-sidebar">
                @if ($explains)
                    <form method="POST" action="{{ route('company-cards.lines.explain', $line) }}" class="card">
                        @csrf
                        <h3 class="sub-title">{{ $line->purpose ? 'Change what it was for' : 'What was it for?' }}</h3>
                        <label class="field">
                            <span>For</span>
                            <input type="text" name="purpose" required maxlength="200" value="{{ old('purpose', $line->purpose) }}" @error('purpose', 'explain') aria-invalid="true" @enderror>
                            @error('purpose', 'explain') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <label class="field">
                            <span>Kind</span>
                            <select name="category" required @error('category', 'explain') aria-invalid="true" @enderror>
                                <option value="">Choose…</option>
                                @foreach (\App\Models\CardTransaction::categories() as $key => $label)
                                    <option value="{{ $key }}" @selected(old('category', $line->category) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('category', 'explain') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </form>
                @endif
                @if ($decides)
                    <form method="POST" action="{{ route('company-cards.lines.decide', $line) }}" class="card">
                        @csrf
                        <input type="hidden" name="explained_at" value="{{ $line->explained_at?->format('Y-m-d H:i:s') }}">
                        <h3 class="sub-title">Decide</h3>
                        <label class="field">
                            <span>Question for {{ $line->card->holder?->name }} <small class="muted">(to query it)</small></span>
                            <textarea name="query_note" rows="2" maxlength="300" @error('query_note', 'decide') aria-invalid="true" @enderror>{{ old('query_note') }}</textarea>
                            @error('query_note', 'decide') <p class="field-error">{{ $message }}</p> @enderror
                        </label>
                        @error('decision', 'decide') <p class="field-error">{{ $message }}</p> @enderror
                        <div class="form-actions">
                            <button type="submit" name="decision" value="approve" class="btn btn-primary">Approve</button>
                            <button type="submit" name="decision" value="query" class="btn">Query it</button>
                        </div>
                    </form>
                @endif
            </aside>
        @endif
    </div>
@endsection
