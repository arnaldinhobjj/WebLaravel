<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Department;
use App\Models\PurchaseOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Each department's yearly budget for purchase orders, against what its
 * people's approved orders have committed and spent.
 */
class BudgetController extends Controller
{
    public function index(Request $request): View
    {
        $year = $this->year($request);
        $budgets = Budget::where('year', $year)->get()->keyBy('department_id');

        $rows = Department::orderBy('name')->get()->map(function (Department $department) use ($budgets, $year): array {
            $budget = $budgets->get($department->id);
            $usage = Budget::usage($department->id, $year);
            $used = $usage['committed'] + $usage['spent'];

            return [
                'department' => $department,
                'budget' => $budget,
                'usage' => $usage,
                'used' => $used,
                'share' => $budget !== null && $budget->amount_cents > 0 ? $used / $budget->amount_cents : null,
                'left' => $budget === null ? null : $budget->amount_cents - $used,
            ];
        });

        return view('budgets.index', [
            'rows' => $rows,
            'year' => $year,
            'years' => range((int) today()->format('Y') + 1, (int) today()->format('Y') - 3),
            'totals' => [
                'budget' => (int) $budgets->sum('amount_cents'),
                'used' => $rows->sum('used'),
            ],
        ]);
    }

    /**
     * Saves every department's amount for the year at once; an empty amount removes that budget.
     */
    public function update(Request $request): RedirectResponse
    {
        $year = $this->year($request);
        $data = $request->validate([
            'amounts' => ['array'],
            'amounts.*' => ['nullable', 'string', 'max:20', 'regex:'.PurchaseOrder::PRICE_PATTERN],
        ], ['amounts.*.regex' => 'Use an amount such as 25000.']);

        $departments = Department::pluck('id')->all();
        $unknown = array_diff(array_map('intval', array_keys($data['amounts'] ?? [])), $departments);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['amounts' => 'Unknown department.']);
        }

        foreach ($data['amounts'] ?? [] as $departmentId => $amount) {
            if ($amount === null || trim($amount) === '') {
                Budget::where('department_id', $departmentId)->where('year', $year)->delete();

                continue;
            }
            Budget::updateOrCreate(['department_id' => (int) $departmentId, 'year' => $year], ['amount_cents' => PurchaseOrder::parseCents($amount)]);
        }

        return redirect()->route('budgets.index', ['year' => $year])->with('status', "Budgets for {$year} saved.");
    }

    private function year(Request $request): int
    {
        $year = (int) $request->input('year', today()->format('Y'));

        return $year >= 2000 && $year <= 2100 ? $year : (int) today()->format('Y');
    }
}
