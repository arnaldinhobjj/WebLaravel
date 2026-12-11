<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\EmergencyLight;
use App\Models\EmergencyLightTest;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Emergency lighting: the lights, their monthly flick tests and the annual
 * full-duration test, recorded a round at a time or light by light.
 */
class EmergencyLightingController extends Controller
{
    public const TABS = ['attention' => 'Needs attention', 'all' => 'All in use', 'retired' => 'Retired'];

    public function index(Request $request): View
    {
        $tab = $request->query('tab');
        $tab = is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'attention';
        $search = trim((string) $request->query('q', ''));

        $lights = EmergencyLight::with(['building', 'lastTest', 'lastAnnualTest'])
            ->when($tab === 'retired', fn ($query) => $query->whereNotNull('retired_on'), fn ($query) => $query->inUse())
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereRaw('lower(reference) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])
                ->orWhereRaw('lower(location) like ? escape \'!\'', [Like::contains(mb_strtolower($search))])))
            ->orderBy('reference')->get();

        $inUse = $tab === 'retired' ? collect() : $lights;
        $order = ['failed' => 0, 'never' => 1, 'overdue' => 2, 'due' => 3, 'ok' => 4, 'retired' => 5];
        if ($tab === 'attention') {
            $lights = $lights->filter(fn (EmergencyLight $light): bool => $light->status() !== 'ok')
                ->sortBy(fn (EmergencyLight $light): string => $order[$light->status()].$light->nextDueOn()->format('Ymd'))->values();
        }

        return view('emergency-lighting.index', [
            'tab' => $tab,
            'search' => $search,
            'lights' => $lights,
            'counts' => $tab === 'retired' ? null : $inUse->countBy(fn (EmergencyLight $light): string => $light->status()),
            'roundLights' => EmergencyLight::inUse()->with('building')->orderBy('reference')->get(),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(EmergencyLight $light): View
    {
        return view('emergency-lighting.show', [
            'light' => $light->load(['building', 'lastTest', 'lastAnnualTest', 'tests.user']),
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $light = EmergencyLight::create($this->validated($request));

        return redirect()->route('emergency-lighting.show', $light)->with('status', "Added {$light->reference}. Give it a flick test to start its record.");
    }

    public function update(Request $request, EmergencyLight $light): RedirectResponse
    {
        $light->update($this->validated($request, $light));

        return redirect()->route('emergency-lighting.show', $light)->with('status', 'Saved.');
    }

    public function retire(EmergencyLight $light): RedirectResponse
    {
        $retiring = $light->retired_on === null;
        $light->update(['retired_on' => $retiring ? today() : null]);

        return redirect()->route('emergency-lighting.show', $light)->with('status', $retiring ? "{$light->reference} retired." : "{$light->reference} is back in use.");
    }

    /**
     * A test of one light.
     */
    public function storeTest(Request $request, EmergencyLight $light): RedirectResponse
    {
        abort_if($light->retired_on !== null, 422, 'That light has been retired.');
        $data = $request->validateWithBag('test', [
            'tested_on' => ['required', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(array_keys(EmergencyLightTest::KINDS))],
            'result' => ['required', Rule::in(array_keys(EmergencyLightTest::RESULTS))],
            'notes' => ['nullable', 'string', 'max:300', Rule::requiredIf($request->input('result') === 'fail')],
        ], [
            'tested_on.before_or_equal' => 'The test can’t be in the future.',
            'notes.required' => 'Say what was wrong.',
        ]);

        $light->tests()->create($data + ['user_id' => CurrentUser::get()->id]);

        $light->refresh();

        return redirect()->route('emergency-lighting.show', $light)->with('status', match (true) {
            $data['result'] === 'fail' => "{$light->reference} failed. Get it repaired, then test it again.",
            $light->standingFailure() !== null => 'Test recorded, but the failed annual 3-hour test still stands. Once it’s repaired, do the 3-hour test again.',
            default => "Test recorded. Next test due {$light->nextDueOn()->format('j M Y')}.",
        });
    }

    /**
     * A round: every light in use (in one building, or everywhere) tested on
     * the same day, all lit apart from those ticked as failed.
     */
    public function storeRound(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('round', [
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'tested_on' => ['required', 'date', 'before_or_equal:today'],
            'kind' => ['required', Rule::in(array_keys(EmergencyLightTest::KINDS))],
            'failed' => ['array'],
            'failed.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:300'],
        ], ['tested_on.before_or_equal' => 'The test can’t be in the future.']);

        $lights = EmergencyLight::inUse()
            ->when($data['building_id'] ?? null, fn ($query, $building) => $query->where('building_id', $building))
            ->orderBy('reference')->get();
        $failed = collect($data['failed'] ?? [])->map(fn ($id): int => (int) $id)->unique();

        $problem = match (true) {
            $lights->isEmpty() => ['failed' => 'There are no lights in use there to test.'],
            $failed->diff($lights->modelKeys())->isNotEmpty() => ['failed' => 'Only tick lights that were in this round.'],
            $failed->isNotEmpty() && trim((string) ($data['notes'] ?? '')) === '' => ['notes' => 'Say what was wrong with the lights that failed.'],
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages($problem)->errorBag('round');
        }

        $me = CurrentUser::get()->id;
        DB::connection((new EmergencyLightTest)->getConnectionName())->transaction(function () use ($lights, $failed, $data, $me): void {
            foreach ($lights as $light) {
                $light->tests()->create([
                    'tested_on' => $data['tested_on'], 'kind' => $data['kind'], 'user_id' => $me,
                    'result' => $failed->contains($light->id) ? 'fail' : 'pass',
                    'notes' => $failed->contains($light->id) ? trim((string) $data['notes']) : null,
                ]);
            }
        });

        $count = $lights->count();
        $message = "Recorded {$count} ".str('light')->plural($count).' tested';
        $message .= $failed->isEmpty() ? ', all lit.' : ": {$failed->count()} failed. Get ".($failed->count() === 1 ? 'it' : 'them').' repaired and test again.';

        return redirect()->route('emergency-lighting.index')->with('status', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?EmergencyLight $light = null): array
    {
        $request->merge(['reference' => Str::upper(trim((string) $request->input('reference')))]);

        return $request->validateWithBag('light', [
            'reference' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9-]+$/', Rule::unique(EmergencyLight::class, 'reference')->ignore($light)],
            'kind' => ['required', Rule::in(array_keys(EmergencyLight::KINDS))],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['required', 'string', 'max:120'],
        ], [
            'reference.unique' => 'There is already a light with that reference.',
            'reference.regex' => 'Use letters, numbers and dashes only.',
            'location.required' => 'Say where the light is.',
        ]);
    }
}
