<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\ContractorVisit;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\User;
use App\Notifications\DueDateReminder;
use App\Support\ContractorDocuments;
use App\Support\CurrentUser;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Contractors on site: signing them in once their paperwork is checked,
 * telling whoever is looking after them, and signing them out, so there's
 * always a list of who's working here.
 */
class ContractorVisitController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab');
        $tab = array_key_exists($tab, ContractorVisit::TABS) ? $tab : 'on_site';
        $onSite = ContractorVisit::onSite()->get(['id', 'headcount', 'expected_out_at', 'signed_out_at']);

        return view('contractors.index', [
            'visits' => ContractorVisit::with(['building', 'host'])->inTab($tab)->orderByDesc('signed_in_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'tab' => $tab,
            'onSiteCount' => $onSite->sum('headcount'),
            'overstaying' => $onSite->filter->isOverstaying()->count(),
            'inductions' => ContractorVisit::validInductions(),
        ]);
    }

    public function create(): View
    {
        return view('contractors.form', ['visit' => new ContractorVisit(['headcount' => 1, 'signed_in_at' => now()]), ...$this->choices()]);
    }

    /**
     * Signs a contractor in. Their risk assessment and method statement must
     * have been checked, they need an in-date site induction on record or to
     * have been inducted just now, and in-date public liability insurance on
     * record or a certificate seen at reception. A supplier missing any
     * certificate the site requires can't be signed in at all.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        if ($data['supplier_id'] !== null && $problems = ContractorDocuments::problems($data['supplier_id'], $this->isSubcontractor($data))) {
            throw ValidationException::withMessages(['supplier_id' => "{$data['company']} can’t be signed in until this is sorted: ".implode('; ', $problems).'.']);
        }
        $onRecord = ContractorVisit::validInductions()->has(ContractorVisit::inductionKey($data['contact_name'], $data['company']));
        $insuredUntil = $this->insuredUntil($data);
        $request->validate([
            'rams_checked' => ['accepted'],
            'inducted' => [Rule::when(! $onRecord, 'accepted')],
            'insurance_seen' => [Rule::when($insuredUntil === null, 'accepted')],
        ], [
            'rams_checked.accepted' => 'Check their risk assessment and method statement before they start.',
            'inducted.accepted' => 'There’s no in-date site induction on record for '.$data['contact_name'].', so induct them first.',
            'insurance_seen.accepted' => 'There’s no in-date public liability insurance on record for '.$data['company'].', so see their certificate first.',
        ]);

        $me = CurrentUser::get();
        $visit = ContractorVisit::create([...$data, 'rams_checked' => true, 'inducted' => true, 'insured_until' => $insuredUntil, 'insurance_seen' => $insuredUntil === null, 'signed_in_at' => now(), 'signed_in_by_id' => $me->id]);

        if ($visit->host && $visit->host->id !== $me->id) {
            $visit->host->notify(new DueDateReminder(
                "Contractor here: {$visit->company}",
                "{$visit->contact_name}".($visit->headcount > 1 ? " and {$this->others($visit->headcount)}" : '')." for {$visit->work}.",
                route('contractors.index', [], false),
            ));
        }

        return redirect()->route('contractors.index')->with('status', "Signed in {$visit->contact_name} from {$visit->company}.");
    }

    public function signOut(ContractorVisit $contractorVisit): RedirectResponse
    {
        abort_if($contractorVisit->signed_out_at !== null, 409, 'Already signed out.');
        // Only the first of two sign-outs at once is kept, so the time they left isn't moved on.
        $signedOut = ContractorVisit::whereKey($contractorVisit->id)->whereNull('signed_out_at')->update(['signed_out_at' => now(), 'updated_at' => now()]);
        abort_unless($signedOut === 1, 409, 'Already signed out.');

        return back()->with('status', "Signed out {$contractorVisit->contact_name} from {$contractorVisit->company}.");
    }

    public function edit(ContractorVisit $contractorVisit): View
    {
        return view('contractors.form', ['visit' => $contractorVisit, ...$this->choices()]);
    }

    /**
     * Corrects a visit. Changing who they're from looks their insurance up
     * again. If that leaves no in-date certificate on record where there
     * was one, or a different supplier has none, the person correcting it
     * has to have seen one, as at sign-in.
     */
    public function update(Request $request, ContractorVisit $contractorVisit): RedirectResponse
    {
        $data = $this->validated($request, signingIn: false);
        $times = $request->validate([
            'signed_in_at' => ['required', 'date', 'before_or_equal:now'],
            'signed_out_at' => ['nullable', 'date', 'after:signed_in_at', 'before_or_equal:now'],
        ], ['signed_out_at.after' => 'They can’t have left before they arrived.']);

        $insurance = [];
        $otherSupplier = $data['supplier_id'] !== $contractorVisit->supplier_id;
        if ($otherSupplier || $data['company'] !== $contractorVisit->company) {
            $insuredUntil = $this->insuredUntil($data);
            $mustHaveSeen = $insuredUntil === null && ($otherSupplier || $contractorVisit->insured_until !== null);
            $request->validate(
                ['insurance_seen' => [Rule::when($mustHaveSeen, 'accepted')]],
                ['insurance_seen.accepted' => 'There’s no in-date public liability insurance on record for '.$data['company'].', so see their certificate first.'],
            );
            $insurance = ['insured_until' => $insuredUntil, 'insurance_seen' => $insuredUntil === null && ($mustHaveSeen || $contractorVisit->insurance_seen)];
        }

        $contractorVisit->update([...$data, ...$insurance, 'signed_in_at' => $times['signed_in_at'], 'signed_out_at' => $times['signed_out_at'] ?? null]);

        return redirect()->route('contractors.index', ['tab' => 'all'])->with('status', 'Saved.');
    }

    /**
     * The date the picked supplier's public liability insurance runs to,
     * when it is in date. A different company typed in, such as a
     * subcontractor, is covered only if the supplier has paid for its
     * insurance to cover subcontractors.
     *
     * @param  array<string, mixed>  $data
     */
    private function insuredUntil(array $data): ?CarbonImmutable
    {
        if ($data['supplier_id'] === null) {
            return null;
        }

        return SupplierCertificate::inDateUntil($data['supplier_id'], 'public_liability', forSubcontractor: $this->isSubcontractor($data));
    }

    /**
     * Whether the company typed in isn't the supplier picked.
     *
     * @param  array<string, mixed>  $data
     */
    private function isSubcontractor(array $data): bool
    {
        return mb_strtolower($data['company']) !== mb_strtolower((string) Supplier::whereKey($data['supplier_id'])->value('name'));
    }

    /**
     * Chooses the certificates a supplier must have in date before anyone
     * from it can be signed in.
     */
    public function saveDocuments(Request $request): RedirectResponse
    {
        $data = $request->validate(['documents' => ['nullable', 'array'], 'documents.*' => [Rule::in(array_keys(SupplierCertificate::TYPES))]]);
        ContractorDocuments::save($data['documents'] ?? []);

        return back()->with('status', ContractorDocuments::required() === []
            ? 'Contractors are signed in whatever certificates their supplier has.'
            : 'Contractors from a supplier can only be signed in while these are in date.');
    }

    private function others(int $headcount): string
    {
        return ($headcount - 1).' '.Str::plural('other', $headcount - 1);
    }

    /**
     * @return array{buildings: mixed, people: mixed, suppliers: mixed}
     */
    private function choices(): array
    {
        return [
            'buildings' => Building::orderBy('name')->get(['id', 'name']),
            'people' => User::orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $signingIn = true): array
    {
        $data = $request->validate([
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'company' => ['nullable', 'string', 'max:120', 'required_without:supplier_id'],
            'contact_name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'headcount' => ['required', 'integer', 'min:1', 'max:'.ContractorVisit::MAX_HEADCOUNT],
            'work' => ['required', 'string', 'max:300'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'host_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'expected_out_at' => ['nullable', 'date', $signingIn ? 'after:now' : 'after:signed_in_at'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'company.required_without' => 'Say which company they’re from, or pick the supplier.',
            'host_id.required' => 'Say who is looking after them.',
            'expected_out_at.after' => $signingIn ? 'The time they leave has to be later than now.' : 'They can’t be due to leave before they arrived.',
        ]);
        $supplier = isset($data['supplier_id']) ? Supplier::find($data['supplier_id']) : null;
        $company = filled($data['company'] ?? null) ? trim($data['company']) : $supplier?->name;
        if ($company === null) {
            throw ValidationException::withMessages(['company' => 'Say which company they’re from, or pick the supplier.']);
        }

        return [
            'supplier_id' => $supplier?->id,
            'company' => $company,
            'contact_name' => trim($data['contact_name']),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'headcount' => (int) $data['headcount'],
            'work' => trim($data['work']),
            'building_id' => $data['building_id'] ?? null,
            'location' => filled($data['location'] ?? null) ? trim($data['location']) : null,
            'host_id' => (int) $data['host_id'],
            'expected_out_at' => $data['expected_out_at'] ?? null,
            'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
        ];
    }
}
