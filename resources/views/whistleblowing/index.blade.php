@extends('layouts.app')

@section('title', 'Whistleblowing')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Whistleblowing</h2>
            <p class="page-sub">Raise a concern about wrongdoing at work: fraud, bribery, danger to people or the environment, breaking the law, or covering any of these up. It goes only to the people who handle these reports. You can give your name or stay anonymous; either way you won’t be treated badly for raising a genuine concern. It’s acknowledged within {{ \App\Models\WhistleblowingReport::ACKNOWLEDGE_WITHIN_DAYS }} days, with feedback within {{ \App\Models\WhistleblowingReport::FEEDBACK_WITHIN_MONTHS }} months.</p>
        </div>
        <a href="{{ route('whistleblowing.follow-up') }}" class="btn">Follow up an anonymous report</a>
    </div>

    @php($raises = auth()->user()->can('whistleblowing.create'))
    <div @class(['ticket-layout' => $raises])>
        <div>
            @if ($handles)
                <nav class="tabs" aria-label="Reports">
                    @foreach (['open' => 'Open', 'closed' => 'Closed'] as $key => $label)
                        <a href="{{ route('whistleblowing.index', ['tab' => $key]) }}" @class(['tab', 'is-active' => $tab === $key]) @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                @if ($reports->isEmpty())
                    <div class="empty-state"><p><strong>No reports here.</strong></p></div>
                @else
                    <div class="card table-scroll">
                        <table class="access-table">
                            <thead><tr><th>Report</th><th>About</th><th>Received</th><th>Next</th><th>Status</th></tr></thead>
                            <tbody>
                                @foreach ($reports as $report)
                                    <tr>
                                        <td class="nowrap"><a href="{{ route('whistleblowing.show', $report) }}">{{ $report->reference }}</a>@if ($report->anonymous) <div class="muted small">Anonymous</div>@endif</td>
                                        <td class="wide-cell">{{ $report->summary }}<div class="muted small">{{ $report->categoryLabel() }}</div></td>
                                        <td class="nowrap">{{ $report->created_at->format('j M Y') }}</td>
                                        <td class="nowrap">
                                            @if ($report->status === 'received')
                                                <span @class(['due-badge', 'is-overdue' => $report->isAcknowledgementLate()])>acknowledge by {{ $report->acknowledgeBy()->format('j M') }}</span>
                                            @elseif ($report->status === 'investigating')
                                                <span @class(['due-badge', 'is-overdue' => $report->isFeedbackLate()])>feedback by {{ $report->feedbackBy()->format('j M') }}</span>
                                            @else
                                                <span class="muted">Closed {{ $report->closed_at?->format('j M Y') }}</span>
                                            @endif
                                        </td>
                                        <td><span @class(['pill', 'status-waiting' => ! $report->isClosed(), 'status-closed' => $report->isClosed()])>{{ $report->statusLabel() }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif

            @if ($mine->isNotEmpty())
                <h3 class="sub-title">Concerns you raised by name</h3>
                <div class="card table-scroll">
                    <table class="access-table">
                        <thead><tr><th>Report</th><th>About</th><th>Raised</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach ($mine as $report)
                                <tr>
                                    <td class="nowrap"><a href="{{ route('whistleblowing.show', $report) }}">{{ $report->reference }}</a></td>
                                    <td class="wide-cell">{{ $report->summary }}</td>
                                    <td class="nowrap">{{ $report->created_at->format('j M Y') }}</td>
                                    <td>{{ $report->statusLabel() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif (! $handles)
                <div class="empty-state"><p>Concerns you raise by name are listed here. Anonymous ones aren’t linked to you: follow them up with their reference and code.</p></div>
            @endif
        </div>

        @if ($raises)
            <aside class="ticket-sidebar">
                <form method="POST" action="{{ route('whistleblowing.store') }}" class="card">
                    @csrf
                    <h3 class="sub-title">Raise a concern</h3>
                    <label class="field">
                        <span>What it’s about</span>
                        <select name="category" required>
                            @foreach (\App\Models\WhistleblowingReport::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>In a few words</span>
                        <input type="text" name="summary" required maxlength="150" value="{{ old('summary') }}" @error('summary') aria-invalid="true" @enderror>
                        @error('summary') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="field">
                        <span>What you’ve seen or know</span>
                        <textarea name="details" rows="6" required maxlength="5000" @error('details') aria-invalid="true" @enderror>{{ old('details') }}</textarea>
                        @error('details') <p class="field-error">{{ $message }}</p> @enderror
                    </label>
                    <label class="check">
                        <input type="checkbox" name="anonymous" value="1" @checked(old('anonymous'))>
                        <span>Stay anonymous. Your name isn’t stored; you’ll get a reference and a code to follow it up. Keep them safe: nobody can recover them.</span>
                    </label>
                    <button type="submit" class="btn btn-primary">Send in confidence</button>
                </form>
            </aside>
        @endif
    </div>
@endsection
