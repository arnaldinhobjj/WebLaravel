@extends('layouts.app')

@section('title', $person->name.'’s skills')

@section('content')
    <a href="{{ route('skills.index') }}" class="back-link"><x-icon name="arrow-left" :size="16" /> Skills matrix</a>

    <div class="page-head">
        <div>
            <h2 class="section-title">{{ $person->name }}’s skills</h2>
            <p class="page-sub">{{ $mayRate ? 'Set how well they can do each skill. Leave a skill blank if it doesn’t apply.' : 'Set by their manager or a training administrator.' }}</p>
        </div>
    </div>

    @if ($skills->isEmpty())
        <div class="empty-state"><p><strong>No skills set up yet.</strong></p></div>
    @else
        <form method="POST" action="{{ route('skills.person.save', $person) }}">
            @csrf
            @method('PUT')
            <div class="card table-scroll">
                <table class="access-table">
                    <thead><tr><th>Skill</th><th>Level</th><th>Rated</th></tr></thead>
                    <tbody>
                        @foreach ($skills as $skill)
                            @php $rating = $ratings->get($skill->id); @endphp
                            <tr>
                                <td class="wide-cell">
                                    {{ $skill->name }}
                                    @if ($skill->category) <div class="muted small">{{ $skill->category }}</div> @endif
                                </td>
                                <td class="nowrap">
                                    @if ($mayRate)
                                        <label class="sr-only" for="level-{{ $skill->id }}">{{ $skill->name }}</label>
                                        <select id="level-{{ $skill->id }}" name="levels[{{ $skill->id }}]">
                                            <option value="">—</option>
                                            @foreach (\App\Models\Skill::LEVELS as $level => $label)
                                                <option value="{{ $level }}" @selected((int) old('levels.'.$skill->id, $rating?->level) === $level)>{{ $level }} · {{ $label }}</option>
                                            @endforeach
                                        </select>
                                    @elseif ($rating)
                                        <span @class(['pill', 'pill-pass' => $rating->level >= \App\Models\Skill::COVER_LEVEL])>{{ $rating->level }} · {{ \App\Models\Skill::LEVELS[$rating->level] }}</span>
                                    @else
                                        <span class="muted">Not rated</span>
                                    @endif
                                </td>
                                <td class="nowrap muted small">{{ $rating ? $rating->assessed_on->format('j M Y').($rating->assessedBy ? ' by '.$rating->assessedBy->name : '') : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @error('levels') <p class="field-error">{{ $message }}</p> @enderror
            @if ($mayRate)
                <button type="submit" class="btn btn-primary">Save</button>
            @endif
        </form>
    @endif
@endsection
