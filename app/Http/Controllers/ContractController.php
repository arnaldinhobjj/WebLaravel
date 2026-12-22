<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Contracts with suppliers, so a renewal is decided on before its notice
 * date rather than found out about afterwards.
 */
class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Contract::TABS) ? $chosen : 'running';
        $term = trim((string) $request->string('q'));
        $supplier = ctype_digit($id = (string) $request->string('supplier')) ? (int) $id : null;

        $contracts = Contract::query()
            ->with(['supplier', 'owner'])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $like = Like::contains(mb_strtolower($term));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(title) like ? escape \'!\'', [$like])->orWhereRaw('lower(reference) like ? escape \'!\'', [$like])
                    ->orWhere(fn (Builder $custom) => CustomFields::orWhereValueLike($custom, 'contracts', $term)));
            })
            ->when($supplier !== null, fn (Builder $query) => $query->where('supplier_id', $supplier))
            ->get();

        $shown = $contracts->filter(fn (Contract $contract): bool => $contract->inTab($tab))
            ->sortBy(fn (Contract $contract): string => $tab === 'ended'
                ? (string) (99999999 - (int) $contract->ends_on->format('Ymd'))
                : ($contract->noticeBy()?->format('Ymd') ?? '99999999').' '.$contract->title)
            ->values();

        return view('contracts.index', [
            'contracts' => $shown,
            'customColumns' => CustomFields::listColumns('contracts', $shown),
            'counts' => collect(Contract::TABS)->map(fn (string $label, string $key): int => $contracts->filter(fn (Contract $contract): bool => $contract->inTab($key))->count()),
            'yearly' => $contracts->reject(fn (Contract $contract): bool => $contract->hasEnded())->sum('annual_value_cents'),
            'tab' => $tab,
            'term' => $term,
            'supplier' => $supplier,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * The form, for a supplier when one is given.
     */
    public function create(Request $request): View
    {
        return view('contracts.form', $this->formData(new Contract([
            'supplier_id' => ctype_digit($id = (string) $request->string('supplier')) ? (int) $id : null,
            'starts_on' => today(),
            'notice_days' => 30,
            'renewal_months' => 12,
            'owner_id' => CurrentUser::get()->id,
        ])));
    }

    public function store(Request $request): RedirectResponse
    {
        $contract = Contract::create($this->validated($request));
        CustomFields::save('contracts', $contract, $request->input('custom', []));

        return redirect()->route('contracts.show', $contract)->with('status', "Added {$contract->title}.");
    }

    public function show(Contract $contract): View
    {
        return view('contracts.show', ['contract' => $contract->load(['supplier', 'owner'])]);
    }

    public function edit(Contract $contract): View
    {
        return view('contracts.form', $this->formData($contract));
    }

    public function update(Request $request, Contract $contract): RedirectResponse
    {
        $contract->update($this->validated($request));
        CustomFields::save('contracts', $contract, $request->input('custom', []));

        return redirect()->route('contracts.show', $contract)->with('status', 'Saved.');
    }

    public function destroy(Contract $contract): RedirectResponse
    {
        $contract->delete();

        return redirect()->route('contracts.index')->with('status', "Removed {$contract->title}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Contract $contract): array
    {
        return [
            'contract' => $contract,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'people' => User::orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists(Supplier::class, 'id')],
            'title' => ['required', 'string', 'max:120'],
            'reference' => ['nullable', 'string', 'max:60'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:starts_on', 'required_if_accepted:auto_renews'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:730'],
            'auto_renews' => ['boolean'],
            'renewal_months' => ['required', 'integer', 'min:1', 'max:120'],
            'annual_value' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'owner_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...CustomFields::rules('contracts'),
        ], ['ends_on.required_if_accepted' => 'A contract that renews by itself needs an end date to renew from.'], CustomFields::attributes('contracts'));
        unset($data['custom']);

        $data['auto_renews'] = (bool) ($data['auto_renews'] ?? false);
        $data['annual_value_cents'] = ($data['annual_value'] ?? '') === '' ? null : PurchaseOrder::parseCents($data['annual_value']);
        unset($data['annual_value']);

        return $data;
    }
}
