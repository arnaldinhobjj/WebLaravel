<?php

namespace App\Http\Controllers;

use App\Models\Building;
use App\Models\PurchaseOrder;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Support\CurrentUser;
use App\Support\Like;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Deliveries coming in and consignments going out. Whoever logs shipments
 * books them; whoever handles them marks them in transit, arrived or cancelled.
 */
class ShipmentController extends Controller
{
    public const PER_PAGE = 30;

    public function index(Request $request): View
    {
        $tab = array_key_exists($chosen = (string) $request->string('tab'), Shipment::TABS) ? $chosen : 'today';
        $filters = [
            'direction' => array_key_exists($direction = (string) $request->string('direction'), Shipment::DIRECTIONS) ? $direction : '',
            'q' => trim((string) $request->string('q')),
        ];

        $shipments = $this->filtered($filters)->inTab($tab)->with(['supplier', 'purchaseOrder', 'building', 'handler']);
        $shipments = in_array($tab, ['done', 'all'], true)
            ? $shipments->orderByDesc('expected_on')->orderByDesc('id')
            : $shipments->orderByRaw('case when expected_on is null then 1 else 0 end')->orderBy('expected_on')->orderBy('id');

        return view('shipments.index', [
            'shipments' => $shipments->paginate(self::PER_PAGE)->withQueryString(),
            'counts' => collect(Shipment::TABS)->map(fn (string $label, string $key): int => $this->filtered($filters)->inTab($key)->count()),
            'tab' => $tab,
            'filters' => $filters,
        ]);
    }

    /**
     * The form, filled in from a purchase order when one is given.
     */
    public function create(Request $request): View
    {
        $shipment = new Shipment(['direction' => $request->string('direction')->toString() === 'outbound' ? 'outbound' : 'inbound', 'expected_on' => today()]);

        if (CurrentUser::get()->can('purchase_orders.view') && ctype_digit($id = (string) $request->string('purchase_order')) && ($order = PurchaseOrder::find((int) $id)) !== null) {
            $shipment->fill(['direction' => 'inbound', 'purchase_order_id' => $order->id, 'supplier_id' => $order->supplier_id, 'title' => "PO #{$order->id} {$order->title}", 'expected_on' => $order->needed_by ?? today()]);
        }

        return view('shipments.form', $this->formData($shipment));
    }

    public function store(Request $request): RedirectResponse
    {
        $shipment = Shipment::create($this->validated($request, null) + ['status' => 'booked', 'created_by_id' => CurrentUser::get()->id]);

        return redirect()->route('shipments.index', ['tab' => 'all', 'q' => "#{$shipment->id}"])->with('status', "Shipment #{$shipment->id} logged.");
    }

    public function edit(Shipment $shipment): View
    {
        return view('shipments.form', $this->formData($shipment));
    }

    public function update(Request $request, Shipment $shipment): RedirectResponse
    {
        $shipment->update($this->validated($request, $shipment));

        return redirect()->route('shipments.index', ['tab' => 'all', 'q' => "#{$shipment->id}"])->with('status', 'Saved.');
    }

    /**
     * Marks it in transit, arrived (which can receive its purchase order) or cancelled.
     */
    public function updateStatus(Request $request, Shipment $shipment): RedirectResponse
    {
        abort_unless($shipment->isOpen(), 403);
        $status = $request->validate(['status' => ['required', Rule::in(['in_transit', 'arrived', 'cancelled'])]])['status'];
        $me = CurrentUser::get();

        if ($status === 'arrived') {
            $orderWasApproved = $shipment->purchaseOrder?->status === 'approved';
            $shipment->markArrived($me);

            return back()->with('status', "Shipment #{$shipment->id} ".mb_strtolower($shipment->statusLabel()).'.'
                .($shipment->isInbound() && $orderWasApproved ? " Purchase order #{$shipment->purchase_order_id} is marked received." : ''));
        }

        $shipment->update(['status' => $status, 'handled_by_id' => $me->id]);

        return back()->with('status', "Shipment #{$shipment->id} is ".mb_strtolower($shipment->statusLabel()).'.');
    }

    public function destroy(Shipment $shipment): RedirectResponse
    {
        $shipment->delete();

        return redirect()->route('shipments.index')->with('status', "Removed shipment #{$shipment->id}.");
    }

    /**
     * @param  array{direction: string, q: string}  $filters
     * @return Builder<Shipment>
     */
    private function filtered(array $filters): Builder
    {
        return Shipment::query()
            ->when($filters['direction'] !== '', fn (Builder $query) => $query->where('direction', $filters['direction']))
            ->when($filters['q'] !== '', function (Builder $query) use ($filters): void {
                $number = ltrim($filters['q'], '#');
                $like = Like::contains(mb_strtolower($filters['q']));
                $query->where(fn (Builder $match) => $match->whereRaw('lower(title) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(tracking_number) like ? escape \'!\'', [$like])
                    ->orWhereRaw('lower(counterparty) like ? escape \'!\'', [$like])
                    ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->whereRaw('lower(name) like ? escape \'!\'', [$like]))
                    ->when(ctype_digit($number), fn (Builder $byNumber) => $byNumber->orWhere('id', (int) $number)));
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Shipment $shipment): array
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(array_keys(Shipment::DIRECTIONS))],
            'title' => ['required', 'string', 'max:160'],
            'supplier_id' => ['nullable', 'integer', Rule::exists(Supplier::class, 'id')],
            'purchase_order_id' => ['nullable', 'integer', Rule::exists(PurchaseOrder::class, 'id')],
            'building_id' => ['nullable', 'integer', Rule::exists(Building::class, 'id')],
            'counterparty' => ['nullable', 'string', 'max:120'],
            'carrier' => ['nullable', 'string', 'max:60'],
            'tracking_number' => ['nullable', 'string', 'max:80'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'expected_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! CurrentUser::get()->can('purchase_orders.view')) {
            $data['purchase_order_id'] = $shipment?->purchase_order_id;
        }
        if ($data['direction'] === 'outbound') {
            $data['purchase_order_id'] = null;
        }
        if (! empty($data['purchase_order_id']) && empty($data['supplier_id'])) {
            $data['supplier_id'] = PurchaseOrder::whereKey($data['purchase_order_id'])->value('supplier_id');
        }

        return $data + array_fill_keys(['supplier_id', 'purchase_order_id', 'building_id', 'packages', 'expected_on'], null);
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Shipment $shipment): array
    {
        return [
            'shipment' => $shipment,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'buildings' => Building::orderBy('name')->get(['id', 'name', 'code']),
            'orders' => CurrentUser::get()->can('purchase_orders.view')
                ? PurchaseOrder::whereIn('status', ['submitted', 'approved'])->orWhere('id', $shipment->purchase_order_id)->orderByDesc('id')->get(['id', 'title'])
                : null,
        ];
    }
}
