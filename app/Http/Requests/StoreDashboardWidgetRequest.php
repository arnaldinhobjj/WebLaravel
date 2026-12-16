<?php

namespace App\Http\Requests;

use App\Enums\DashboardWidgetType;
use App\Enums\WidgetScope;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDashboardWidgetRequest extends DashboardWidgetRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(DashboardWidgetType::class)],
            'scope' => ['nullable', Rule::enum(WidgetScope::class)],
            'source' => ['nullable', 'string'],
            'position' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Ticket widgets need access to tickets; a table widget needs a table the
     * person may see.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $type = DashboardWidgetType::tryFrom((string) $this->input('type'));
                if ($type === null || $validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($type->isAboutTickets() && ! $this->editor()->can('tickets.view')) {
                    $validator->errors()->add('type', 'You don’t have access to tickets.');
                }

                if ($type === DashboardWidgetType::WhosIn && ! $this->editor()->can('whereabouts.view')) {
                    $validator->errors()->add('type', 'You don’t have access to the in/out board.');
                }

                if ($type === DashboardWidgetType::Anniversaries && ! $this->editor()->can('directory.view')) {
                    $validator->errors()->add('type', 'You don’t have access to the people directory.');
                }

                if ($type === DashboardWidgetType::ChecksDue && ! collect(DashboardWidgetType::CHECKS_DUE_PERMISSIONS)->contains(fn (string $permission): bool => $this->editor()->can($permission))) {
                    $validator->errors()->add('type', 'You don’t have access to any of the safety registers.');
                }

                if ($type === DashboardWidgetType::ExpiringSoon && ! $this->editor()->can('expiring-soon')) {
                    $validator->errors()->add('type', 'You don’t have access to any of the registers with end dates.');
                }

                if ($type === DashboardWidgetType::MonthlyTrends && ! collect(DashboardWidgetType::TREND_PERMISSIONS)->contains(fn (string $permission): bool => $this->editor()->can($permission))) {
                    $validator->errors()->add('type', 'You don’t have access to tickets, incidents or inspections.');
                }

                if ($type === DashboardWidgetType::Table) {
                    $available = $this->tables()->availableTo($this->editor());
                    if ($available === []) {
                        $validator->errors()->add('type', 'You don’t have access to any tables.');
                    } elseif ($this->filled('source') && ! isset($available[$this->input('source')])) {
                        $validator->errors()->add('source', 'Pick a table you have access to.');
                    }
                }
            },
        ];
    }
}
