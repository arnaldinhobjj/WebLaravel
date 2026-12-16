{{-- Root cause: investigators fill in the 5 whys and the fishbone; everyone who can see the incident reads them. --}}
@php
    $analysis = $incident->rootCause();
    $whys = old('whys', $analysis['whys']);
    $fishbone = old('fishbone', $analysis['fishbone']);
@endphp
<section class="card root-cause" id="root-cause" aria-labelledby="root-cause-title">
    <h3 class="sub-title" id="root-cause-title">Root cause</h3>
    @if ($canInvestigate)
        <form method="POST" action="{{ route('incidents.root-cause.update', $incident) }}">
            @csrf
            @method('PUT')
            <details @if (array_filter($analysis['whys']) || ! array_filter($analysis['fishbone'])) open @endif>
                <summary>5 whys <small class="muted">ask “why?” until you reach something you can fix</small></summary>
                <ol class="root-cause-whys">
                    @foreach (range(0, \App\Models\Incident::WHYS - 1) as $step)
                        <li>
                            <label class="field">
                                <span>{{ $step === 0 ? 'Why did “'.$incident->title.'” happen?' : 'Why did that happen?' }}</span>
                                <input type="text" name="whys[{{ $step }}]" maxlength="500" value="{{ $whys[$step] ?? '' }}" @error("whys.{$step}") aria-invalid="true" @enderror>
                            </label>
                        </li>
                    @endforeach
                </ol>
            </details>
            <details @if (array_filter($analysis['fishbone'])) open @endif>
                <summary>Fishbone <small class="muted">what contributed, from each direction</small></summary>
                <div class="root-cause-fishbone">
                    @foreach (\App\Models\Incident::FISHBONE as $branch => $label)
                        <label class="field">
                            <span>{{ $label }}</span>
                            <textarea name="fishbone[{{ $branch }}]" rows="2" maxlength="1000">{{ $fishbone[$branch] ?? '' }}</textarea>
                        </label>
                    @endforeach
                </div>
            </details>
            <label class="field">
                <span>Root cause <small>(in one sentence)</small></span>
                <input type="text" name="root_cause" maxlength="1000" value="{{ old('root_cause', $analysis['root_cause']) }}" placeholder="e.g. No check that the guard was refitted after cleaning">
                @error('root_cause') <p class="field-error">{{ $message }}</p> @enderror
            </label>
            <div class="form-actions">
                <button type="submit" class="btn">Save root cause</button>
                <span class="muted small">Then add corrective actions below that remove it.</span>
            </div>
        </form>
    @elseif ($incident->hasRootCause())
        @if ($analysis['root_cause'] !== '')
            <p><strong>{{ $analysis['root_cause'] }}</strong></p>
        @endif
        @if (array_filter($analysis['whys']))
            <ol class="root-cause-whys">
                @foreach (array_filter($analysis['whys']) as $answer)
                    <li>{{ $answer }}</li>
                @endforeach
            </ol>
        @endif
        @if (array_filter($analysis['fishbone']))
            <dl class="profile-facts">
                @foreach (array_filter($analysis['fishbone']) as $branch => $factor)
                    <dt>{{ \App\Models\Incident::FISHBONE[$branch] }}</dt><dd>{{ $factor }}</dd>
                @endforeach
            </dl>
        @endif
    @else
        <p class="muted">The investigator hasn’t worked out the root cause yet.</p>
    @endif
</section>
