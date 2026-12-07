<?php

namespace App\Support;

use App\Models\User;

/**
 * Every CSV export, for the Exports page. Each needs the permission its
 * page needs; the export takes everything (filter on the page for less).
 */
class Exports
{
    /**
     * @var list<array{label: string, description: string, route: string, params: array<string, string>, page: string, can: string}>
     */
    public const ALL = [
        ['label' => 'Tickets', 'description' => 'Every ticket you can see, with status, people, dates and a link.', 'route' => 'tickets.export', 'params' => ['status' => 'all'], 'page' => 'tickets.index', 'can' => 'tickets.view'],
        ['label' => 'Visitors', 'description' => 'Every visit: who, their host, badge, and when they arrived and left.', 'route' => 'visitors.export', 'params' => ['view' => 'all'], 'page' => 'visitors.index', 'can' => 'visitors.view'],
        ['label' => 'Meter readings', 'description' => 'Every reading with the use and daily average since the one before.', 'route' => 'utilities.export', 'params' => [], 'page' => 'utilities.index', 'can' => 'utilities.view'],
        ['label' => 'Stock', 'description' => 'Each item, how many are in every warehouse and whether it is low.', 'route' => 'stock.export', 'params' => [], 'page' => 'stock.index', 'can' => 'stock.view'],
        ['label' => 'Purchase orders', 'description' => 'Each order with its supplier, total, status and who decided.', 'route' => 'purchase-orders.export', 'params' => [], 'page' => 'purchase-orders.index', 'can' => 'purchase_orders.view'],
        ['label' => 'Invoices', 'description' => 'Each invoice with its order, due date, approval and payment.', 'route' => 'invoices.export', 'params' => [], 'page' => 'invoices.index', 'can' => 'invoices.view'],
        ['label' => 'Asset report', 'description' => 'Each piece of equipment with its cost, age and value on the books today.', 'route' => 'reports.assets.export', 'params' => [], 'page' => 'reports.assets', 'can' => 'reports.assets'],
        ['label' => 'Training gaps', 'description' => 'Each person missing, or about to lose, training a team of theirs requires.', 'route' => 'reports.training-gaps.export', 'params' => [], 'page' => 'reports.training-gaps', 'can' => 'training.view'],
        ['label' => 'Waste', 'description' => 'This year’s collections with stream, weight, contractor and transfer note.', 'route' => 'waste.export', 'params' => [], 'page' => 'waste.index', 'can' => 'waste.view'],
        ['label' => 'Overtime', 'description' => 'This month’s approved hours per person by rate, for payroll.', 'route' => 'overtime.totals.export', 'params' => [], 'page' => 'overtime.totals', 'can' => 'overtime.approve'],
        ['label' => 'Expenses', 'description' => 'This month’s approved expense claims, one per line, for payroll.', 'route' => 'expenses.totals.export', 'params' => [], 'page' => 'expenses.totals', 'can' => 'expenses.approve'],
        ['label' => 'Compliance report', 'description' => 'This month’s figures and the twelve-month trend.', 'route' => 'reports.compliance.export', 'params' => [], 'page' => 'reports.compliance', 'can' => 'reports.compliance'],
    ];

    /**
     * The exports the person may download.
     *
     * @return list<array{label: string, description: string, route: string, params: array<string, string>, page: string, can: string}>
     */
    public static function for(User $person): array
    {
        return array_values(array_filter(self::ALL, fn (array $export): bool => $person->hasPermission($export['can'])));
    }
}
