@extends('layouts.app')

@section('title', 'Response targets')

@section('content')
    <div class="page-head">
        <div>
            <h2 class="section-title">Response targets</h2>
            <p class="page-sub">How soon a ticket should get its first reply and be resolved, by priority, in hours from when it was opened. Leave a box empty for no target. The assignee is warned when three quarters of the time has gone, and again if the target is missed.</p>
        </div>
        <a href="{{ route('tickets.index') }}" class="btn">Back to tickets</a>
    </div>

    <form method="POST" action="{{ route('tickets.targets.update') }}" class="narrow-form">
        @csrf
        @method('PUT')
        <fieldset class="card" @disabled(! $canEdit)>
            <div>
                <table class="access-table">
                    <thead>
                        <tr><th scope="col">Priority</th><th scope="col">First reply within (hours)</th><th scope="col">Resolved within (hours)</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($priorities as $priority)
                            <tr>
                                <th scope="row">{{ $priority->label() }}</th>
                                @foreach (['respond', 'resolve'] as $kind)
                                    <td>
                                        <input type="number" min="1" max="2000" name="targets[{{ $priority->value }}][{{ $kind }}]" value="{{ old("targets.{$priority->value}.{$kind}", $targets[$priority->value][$kind]) }}" aria-label="{{ $priority->label() }}: {{ $kind === 'respond' ? 'first reply within' : 'resolved within' }} hours" @error("targets.{$priority->value}.{$kind}") aria-invalid="true" @enderror>
                                        @error("targets.{$priority->value}.{$kind}") <p class="field-error">{{ $message }}</p> @enderror
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted small">Hours count round the clock, nights and weekends included. Changes apply to new tickets and to tickets whose priority changes.</p>
        </fieldset>

        @if ($canEdit)
            <div class="form-actions"><button type="submit" class="btn btn-primary">Save targets</button></div>
        @endif
    </form>
@endsection
