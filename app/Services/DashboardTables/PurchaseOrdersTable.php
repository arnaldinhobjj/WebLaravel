<?php

namespace App\Services\DashboardTables;

use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Purchase orders, by the same tabs as the purchase order list. "To
 * approve" is only offered to approvers and never lists their own.
 */
class PurchaseOrdersTable extends TableSource
{
    public function key(): string
    {
        return 'purchase_orders';
    }

    public function label(): string
    {
        return 'Purchase orders';
    }

    public function description(): string
    {
        return 'Purchase orders, such as the ones waiting for your approval or your own.';
    }

    public function isAvailableTo(User $person): bool
    {
        return $person->can('purchase_orders.view');
    }

    public function columns(User $person): array
    {
        return ['number' => 'Order', 'title' => 'Title', 'supplier' => 'Supplier', 'status' => 'Status', 'requester' => 'Requested by', 'needed_by' => 'Needed by', 'total' => 'Total'];
    }

    public function defaultColumns(): array
    {
        return ['number', 'title', 'status', 'total'];
    }

    public function filters(User $person): array
    {
        $tabs = PurchaseOrder::TABS;
        if (! $person->can('purchase_orders.approve')) {
            unset($tabs['approve']);
        }
        unset($tabs['all']);

        return ['tab' => ['label' => 'Show', 'options' => ['' => 'All orders'] + $tabs, 'default' => $person->can('purchase_orders.approve') ? 'approve' : 'mine']];
    }

    protected function query(User $viewer, array $filters): Builder
    {
        $tab = $filters['tab'] ?? '';

        return PurchaseOrder::query()
            ->inTab($tab === '' ? 'all' : $tab, $viewer)
            ->with(['supplier', 'requester'])
            ->orderByDesc('id');
    }

    /**
     * @param  PurchaseOrder  $row
     */
    protected function cell(Model $row, string $column): string
    {
        return match ($column) {
            'number' => "#{$row->id}",
            'title' => $row->title,
            'supplier' => $row->supplier?->name ?? '—',
            'status' => $row->statusLabel(),
            'requester' => $row->requester?->name ?? '—',
            'needed_by' => $row->needed_by?->format('j M Y') ?? '—',
            'total' => PurchaseOrder::money($row->total_cents),
            default => '',
        };
    }

    /**
     * @param  PurchaseOrder  $row
     */
    protected function rowUrl(Model $row, User $viewer): ?string
    {
        return route('purchase-orders.show', $row);
    }

    protected function listUrl(User $viewer, array $filters): ?string
    {
        return route('purchase-orders.index', ['tab' => ($filters['tab'] ?? '') === '' ? 'all' : $filters['tab']]);
    }
}
