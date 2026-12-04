<?php

namespace App\Services\DashboardTables;

use App\Models\Invoice;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Approvals;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Supplier invoices, by the same tabs as the invoice list, plus the ones
 * waiting for the viewer's own approval.
 */
class InvoicesTable extends TableSource
{
    public function key(): string
    {
        return 'invoices';
    }

    public function label(): string
    {
        return 'Invoices';
    }

    public function description(): string
    {
        return 'Supplier invoices, such as the overdue ones or those waiting for your approval.';
    }

    public function isAvailableTo(User $person): bool
    {
        return $person->can('invoices.view');
    }

    public function columns(User $person): array
    {
        return ['number' => 'Invoice', 'supplier' => 'Supplier', 'status' => 'Status', 'due_on' => 'Due', 'amount' => 'Amount'];
    }

    public function defaultColumns(): array
    {
        return ['number', 'supplier', 'due_on', 'amount'];
    }

    public function filters(User $person): array
    {
        $tabs = Invoice::TABS;
        unset($tabs['all']);
        if ($person->can('invoices.approve')) {
            $tabs = ['for_me' => 'Waiting for my approval'] + $tabs;
        }

        return ['tab' => ['label' => 'Show', 'options' => ['' => 'All invoices'] + $tabs, 'default' => $person->can('invoices.approve') ? 'for_me' : 'overdue']];
    }

    protected function query(User $viewer, array $filters): Builder
    {
        $tab = $filters['tab'] ?? '';

        return ($tab === 'for_me' ? Approvals::invoices($viewer) ?? Invoice::whereRaw('1 = 0') : Invoice::query()->inTab($tab))
            ->with('supplier')
            ->orderBy('due_on')
            ->orderBy('id');
    }

    /**
     * @param  Invoice  $row
     */
    protected function cell(Model $row, string $column): string
    {
        return match ($column) {
            'number' => $row->number,
            'supplier' => $row->supplier->name,
            'status' => $row->statusLabel(),
            'due_on' => $row->due_on->format('j M Y').($row->isOverdue() ? ' (overdue)' : ''),
            'amount' => PurchaseOrder::money($row->amount_cents),
            default => '',
        };
    }

    /**
     * @param  Invoice  $row
     */
    protected function rowUrl(Model $row, User $viewer): ?string
    {
        return route('invoices.show', $row);
    }

    protected function listUrl(User $viewer, array $filters): ?string
    {
        $tab = $filters['tab'] ?? '';

        return $tab === 'for_me' ? route('approvals.index') : route('invoices.index', ['tab' => $tab === '' ? 'all' : $tab]);
    }
}
