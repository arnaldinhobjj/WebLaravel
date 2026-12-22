<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\Equipment;
use App\Models\PurchaseOrder;
use App\Models\StoredFile;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentUser;
use App\Support\CustomFields;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The equipment register: what Fort Vale owns, where it is, who has it,
 * and its repairs and maintenance.
 */
class EquipmentController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $me = CurrentUser::get();
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Equipment::TABS) ? $chosen : 'all';
        $filters = [
            'q' => trim((string) $request->string('q')),
            'category' => array_key_exists($chosen = (string) $request->string('category'), Equipment::CATEGORIES) ? $chosen : '',
            'building' => ctype_digit($chosen = (string) $request->string('building')) ? $chosen : '',
        ];

        $filtered = fn (): Builder => Equipment::query()
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(name) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(asset_tag) like ? escape \'!\'', [$like])->orWhereRaw('lower(serial) like ? escape \'!\'', [$like])
                    ->orWhere(fn (Builder $custom) => CustomFields::orWhereValueLike($custom, 'equipment', $filters['q'])));
            })
            ->when($filters['category'] !== '', fn (Builder $query) => $query->where('category', $filters['category']))
            ->when($filters['building'] !== '', fn (Builder $query) => $query->where('building_id', (int) $filters['building']));

        $equipment = $filtered()->inTab($tab, $me)->with(['building', 'assignedTo', 'currentLoan', 'lastCalibration'])
            ->orderBy($tab === 'warranty' ? 'warranty_ends_on' : 'name')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return view('equipment.index', [
            'equipment' => $equipment,
            'customColumns' => CustomFields::listColumns('equipment', $equipment->getCollection()),
            'counts' => collect(Equipment::TABS)->map(fn (string $label, string $key): int => $filtered()->inTab($key, $me)->count()),
            'tab' => $tab,
            'filters' => $filters,
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    public function create(): View
    {
        return view('equipment.form', $this->formData(new Equipment(['status' => 'in_use', 'category' => 'tools'])));
    }

    public function store(Request $request): RedirectResponse
    {
        $equipment = Equipment::create($this->validated($request, null));
        CustomFields::save('equipment', $equipment, $request->input('custom', []));

        return redirect()->route('equipment.show', $equipment)->with('status', "Added {$equipment->label()}.");
    }

    public function show(Equipment $equipment): View
    {
        $me = CurrentUser::get();

        return view('equipment.show', [
            'equipment' => $equipment->load(['building', 'assignedTo', 'supplier', 'currentLoan.borrower', 'lastCalibration']),
            'calibrations' => $equipment->calibrations()->with('recordedBy')->limit(20)->get(),
            'certificates' => StoredFile::where('attachable_type', 'calibration')->whereIn('attachable_id', $equipment->calibrations()->limit(20)->pluck('id')->map(fn (int $id): string => (string) $id))->orderBy('id')->get()->groupBy('attachable_id'),
            'loans' => $equipment->loans()->with(['borrower', 'lender', 'receiver'])->limit(20)->get(),
            'people' => $me->can('equipment.lend') && $equipment->canBeLent() ? User::orderBy('name')->get(['id', 'name']) : null,
            'workOrders' => $me->can('work_orders.view') ? $equipment->workOrders()->with('assignee')->limit(50)->get() : null,
            'tasks' => $me->can('maintenance.view') ? $equipment->maintenanceTasks()->with('assignee')->get() : null,
        ]);
    }

    /**
     * Lends it to someone until a date.
     */
    public function lend(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists(User::class, 'id')],
            'due_back_on' => ['nullable', 'date', 'after_or_equal:today'],
            'purpose' => ['nullable', 'string', 'max:200'],
        ], ['due_back_on.after_or_equal' => 'The date it comes back can’t be in the past.']);

        $borrower = User::findOrFail($data['user_id']);
        $equipment->lendTo($borrower, CurrentUser::get(), $data['due_back_on'] ?? null, $data['purpose'] ?? null);

        return redirect()->route('equipment.show', $equipment)->with('status', "Lent {$equipment->label()} to {$borrower->name}.");
    }

    /**
     * Takes it back from whoever has it, into store or into repair.
     */
    public function takeBack(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate([
            'needs_repair' => ['boolean'],
            'return_note' => ['nullable', 'required_if_accepted:needs_repair', 'string', 'max:200'],
        ], ['return_note.required_if_accepted' => 'Say what is wrong with it.']);

        abort_if($equipment->currentLoan === null, 404);
        $loan = $equipment->takeBack(CurrentUser::get(), (bool) ($data['needs_repair'] ?? false), $data['return_note'] ?? null);

        return redirect()->route('equipment.show', $equipment)->with('status', "{$equipment->label()} is back from {$loan->borrower->name}".($equipment->status === 'in_repair' ? ' and needs repair.' : '.'));
    }

    public function edit(Equipment $equipment): View
    {
        return view('equipment.form', $this->formData($equipment));
    }

    public function update(Request $request, Equipment $equipment): RedirectResponse
    {
        $equipment->update($this->validated($request, $equipment));
        CustomFields::save('equipment', $equipment, $request->input('custom', []));

        return redirect()->route('equipment.show', $equipment)->with('status', 'Saved.');
    }

    /**
     * Removes equipment added by mistake. Equipment with work orders stays
     * for the record; retire it instead.
     */
    public function destroy(Equipment $equipment): RedirectResponse
    {
        if ($equipment->workOrders()->exists()) {
            return back()->with('status', "{$equipment->label()} has work orders, so it stays on record. Retire it instead.");
        }

        $equipment->delete();

        return redirect()->route('equipment.index')->with('status', "Removed {$equipment->label()}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Equipment $equipment): array
    {
        return [
            'equipment' => $equipment,
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
            'people' => User::orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Equipment $equipment): array
    {
        $request->merge(['asset_tag' => strtoupper(trim((string) $request->input('asset_tag')))]);

        $data = $request->validate([
            'asset_tag' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9-]+$/', Rule::unique(Equipment::class, 'asset_tag')->ignore($equipment)],
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::in(array_keys(Equipment::CATEGORIES))],
            'status' => ['required', Rule::in(array_keys(Equipment::STATUSES))],
            'serial' => ['nullable', 'string', 'max:80'],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'location' => ['nullable', 'string', 'max:120'],
            'assigned_to_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'purchased_on' => ['nullable', 'date'],
            'purchase_cost' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'warranty_ends_on' => ['nullable', 'date', 'after_or_equal:purchased_on'],
            'calibration_every_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'useful_life_years' => ['nullable', 'integer', 'min:1', 'max:50'],
            'residual' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'disposed_on' => ['nullable', 'date', 'before_or_equal:today', 'after_or_equal:purchased_on', 'prohibited_unless:status,retired', 'required_with:disposal_proceeds'],
            'disposal_proceeds' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...CustomFields::rules('equipment'),
        ], [
            'asset_tag.unique' => 'Another piece of equipment has this asset tag.',
            'asset_tag.regex' => 'Use letters, numbers and dashes only.',
            'disposed_on.prohibited_unless' => 'Only retired equipment can be disposed of: set the status to Retired.',
            'disposed_on.required_with' => 'Say when it was sold.',
        ], CustomFields::attributes('equipment'));
        unset($data['custom']);

        foreach (['purchase_cost' => 'purchase_cost_cents', 'residual' => 'residual_cents', 'disposal_proceeds' => 'disposal_cents'] as $field => $column) {
            $data[$column] = ($data[$field] ?? '') === '' ? null : PurchaseOrder::parseCents($data[$field]);
            unset($data[$field]);
        }

        if ($data['residual_cents'] !== null && ($data['purchase_cost_cents'] === null || $data['residual_cents'] > $data['purchase_cost_cents'])) {
            throw ValidationException::withMessages(['residual' => 'The residual value can’t be more than the cost.']);
        }

        return $data;
    }
}
