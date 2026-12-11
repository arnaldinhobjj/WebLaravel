<?php

namespace App\Http\Controllers;

use App\Models\ItRenewal;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Domains and certificates: what runs out when, who renews it, and a log
 * of each renewal. Ones no longer needed are retired rather than deleted.
 */
class ItRenewalController extends Controller
{
    public function index(Request $request): View
    {
        $tab = $request->query('tab') === 'retired' ? 'retired' : 'active';
        $kind = array_key_exists((string) $request->query('kind'), ItRenewal::KINDS) ? (string) $request->query('kind') : null;
        $active = ItRenewal::with('owner')->where('status', 'active')->orderBy('expires_on')->orderBy('name')->get();

        return view('renewals.index', [
            'tab' => $tab,
            'kind' => $kind,
            'renewals' => ($tab === 'active' ? $active : ItRenewal::with('owner')->where('status', 'retired')->orderByDesc('retired_on')->orderBy('name')->get())
                ->when($kind, fn ($renewals) => $renewals->where('kind', $kind))->values(),
            'expired' => $active->filter->isExpired()->count(),
            'soon' => $active->filter->isExpiringSoon()->count(),
            'within90' => $active->filter(fn (ItRenewal $renewal): bool => ! $renewal->isExpired() && $renewal->expires_on->lte(today()->addDays(90)))->count(),
            'manual' => $active->where('auto_renews', false)->count(),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $renewal = ItRenewal::create([...$this->validated($request), 'status' => 'active']);

        return redirect()->route('renewals.show', $renewal)->with('status', "{$renewal->name} added. It runs out on {$renewal->expires_on->format('j M Y')}.");
    }

    public function show(ItRenewal $itRenewal): View
    {
        return view('renewals.show', [
            'renewal' => $itRenewal->load(['owner', 'logs.renewedBy']),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, ItRenewal $itRenewal): RedirectResponse
    {
        $itRenewal->update($this->validated($request, 'details'));

        return redirect()->route('renewals.show', $itRenewal)->with('status', 'Saved.');
    }

    /**
     * Records a renewal: the new expiry has to be later than the current one.
     */
    public function renew(Request $request, ItRenewal $itRenewal): RedirectResponse
    {
        $data = $request->validateWithBag('renew', [
            'expires_on' => ['required', 'date', 'after:'.$itRenewal->expires_on->toDateString(), 'after:today', 'before:'.today()->addYears(11)->toDateString()],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'expires_on.after' => 'The new expiry has to be after '.$itRenewal->expires_on->format('j M Y').' and in the future.',
        ]);

        DB::connection(config('fortvale.connections.people'))->transaction(function () use ($itRenewal, $data): void {
            $previous = $itRenewal->expires_on->toDateString();
            $changed = ItRenewal::whereKey($itRenewal->id)->where('status', 'active')->whereDate('expires_on', $previous)
                ->update(['expires_on' => $data['expires_on'], 'updated_at' => now()]);
            abort_unless($changed === 1, 409, 'Someone else has just renewed or retired it; reload the page.');

            $itRenewal->logs()->create([
                'renewed_on' => today(), 'previous_expires_on' => $previous, 'expires_on' => $data['expires_on'],
                'note' => filled($data['note'] ?? null) ? trim($data['note']) : null, 'renewed_by_id' => CurrentUser::get()->id,
            ]);
        });

        return redirect()->route('renewals.show', $itRenewal)->with('status', 'Renewed until '.$itRenewal->fresh()->expires_on->format('j M Y').'.');
    }

    public function retire(Request $request, ItRenewal $itRenewal): RedirectResponse
    {
        $data = $request->validateWithBag('retire', [
            'retired_reason' => ['required', 'string', 'max:300'],
        ], ['retired_reason.required' => 'Say why it’s no longer needed.']);

        $changed = ItRenewal::whereKey($itRenewal->id)->where('status', 'active')
            ->update(['status' => 'retired', 'retired_on' => today()->toDateString(), 'retired_reason' => trim($data['retired_reason']), 'updated_at' => now()]);
        abort_unless($changed === 1, 409, 'It has already been retired; reload the page.');

        return redirect()->route('renewals.show', $itRenewal)->with('status', 'Retired. It won’t be flagged any more.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, string $bag = 'default'): array
    {
        $data = $request->validateWithBag($bag, [
            'kind' => ['required', Rule::in(array_keys(ItRenewal::KINDS))],
            'name' => ['required', 'string', 'max:150'],
            'provider' => ['nullable', 'string', 'max:100'],
            'expires_on' => ['required', 'date', 'after:'.today()->subYears(2)->toDateString(), 'before:'.today()->addYears(11)->toDateString()],
            'auto_renews' => ['nullable', 'boolean'],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'used_for' => ['nullable', 'string', 'max:500'],
        ], [
            'name.required' => 'Give the domain or what the certificate is for, e.g. fortvale.co.uk.',
        ]);

        $data['name'] = trim($data['name']);
        if ($data['kind'] === 'domain') {
            $data['name'] = mb_strtolower($data['name']);
            if (! preg_match(ItRenewal::DOMAIN_PATTERN, $data['name'])) {
                throw ValidationException::withMessages(['name' => 'That doesn’t look like a domain name, e.g. fortvale.co.uk.'])->errorBag($bag);
            }
        }

        return [...$data, 'auto_renews' => (bool) ($data['auto_renews'] ?? false)];
    }
}
