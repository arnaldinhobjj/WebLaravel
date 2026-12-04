<?php

namespace App\Models;

use Database\Factories\BudgetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How much a department may spend on purchase orders in a year. Orders count
 * against the requester's department in the year they were approved:
 * approved ones are committed, received ones are spent.
 */
#[Fillable(['department_id', 'year', 'amount_cents', 'notes'])]
class Budget extends Model
{
    /** @use HasFactory<BudgetFactory> */
    use HasFactory;

    /** From this share of the budget used, it is flagged. */
    public const WARN_AT = 0.9;

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['department_id' => 'integer', 'year' => 'integer', 'amount_cents' => 'integer'];
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Committed (approved), spent (received) and waiting (submitted) totals in
     * cents for a department's orders in a year.
     *
     * @return array{committed: int, spent: int, waiting: int}
     */
    public static function usage(int $departmentId, int $year): array
    {
        $orders = fn (): Builder => PurchaseOrder::whereIn('requested_by_id', User::where('department_id', $departmentId)->select('id'));
        $inYear = fn (Builder $query, string $column): Builder => $query->whereBetween($column, [Carbon::create($year)->startOfYear(), Carbon::create($year)->endOfYear()]);

        return [
            'committed' => (int) $inYear($orders()->where('status', 'approved'), 'decided_at')->sum('total_cents'),
            'spent' => (int) $inYear($orders()->where('status', 'received'), 'decided_at')->sum('total_cents'),
            'waiting' => (int) $inYear($orders()->where('status', 'submitted'), 'submitted_at')->sum('total_cents'),
        ];
    }

    /**
     * For an order waiting for approval: the requester's department budget
     * this year, what is already used, and what would be left after approving.
     *
     * @return array{department: string, year: int, budget: int, used: int, left_after: int}|null
     */
    public static function checkFor(PurchaseOrder $order): ?array
    {
        $departmentId = $order->requester?->department_id;
        $year = (int) today()->format('Y');
        $budget = $departmentId === null ? null : self::where('department_id', $departmentId)->where('year', $year)->first();
        if ($budget === null) {
            return null;
        }

        $usage = self::usage($departmentId, $year);
        $used = $usage['committed'] + $usage['spent'];

        return [
            'department' => $budget->department->name,
            'year' => $year,
            'budget' => $budget->amount_cents,
            'used' => $used,
            'left_after' => $budget->amount_cents - $used - $order->total_cents,
        ];
    }
}
