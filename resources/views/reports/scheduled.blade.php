@extends('layouts.app')

@section('title', 'Emailed reports')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Emailed reports</h2>
            <p class="page-sub">Get a report as a PDF in your inbox, built with what you can see on the day it goes. Weekly reports come on Mondays and monthly ones on the 1st.</p>
        </div>
    </div>

    @if ($reports === [])
        <div class="empty-state"><p><strong>There are no reports you can have emailed.</strong></p></div>
    @else
        <form method="POST" action="{{ route('reports.scheduled.update') }}" class="card narrow-form">
            @csrf
            @method('PUT')
            <table class="access-table">
                <thead><tr><th>Report</th><th>Send it</th><th></th></tr></thead>
                <tbody>
                    @foreach ($reports as $key => $report)
                        <tr>
                            <td><a href="{{ route($report['route']) }}">{{ $report['label'] }}</a></td>
                            <td>
                                <select name="reports[{{ $key }}]" aria-label="How often to send {{ $report['label'] }}">
                                    <option value="">Never</option>
                                    @foreach ($report['frequencies'] as $frequency)
                                        <option value="{{ $frequency }}" @selected(($chosen[$key] ?? null) === $frequency)>{{ \App\Models\ReportSubscription::FREQUENCIES[$frequency] }}</option>
                                    @endforeach
                                </select>
                                @error("reports.{$key}") <p class="field-error">{{ $message }}</p> @enderror
                            </td>
                            <td><a href="{{ route('reports.scheduled.preview', $key) }}" target="_blank" rel="noopener">See the PDF</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
        </form>
    @endif
@endsection
