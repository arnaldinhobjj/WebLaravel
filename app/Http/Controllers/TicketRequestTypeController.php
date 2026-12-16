<?php

namespace App\Http\Controllers;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\TicketRequestType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The request catalogue: the forms people pick from when they open a ticket,
 * each with its own questions. Forms are switched off rather than deleted,
 * so tickets raised with them still say which form they came from.
 */
class TicketRequestTypeController extends Controller
{
    public function index(): View
    {
        return view('tickets.catalogue', [
            'types' => TicketRequestType::orderByDesc('is_active')->orderBy('name')->get(),
            'editing' => null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = TicketRequestType::create($this->validated($request));

        return redirect()->route('tickets.catalogue.index')->with('status', "Added “{$type->name}” to the catalogue.");
    }

    public function edit(TicketRequestType $requestType): View
    {
        return view('tickets.catalogue', [
            'types' => TicketRequestType::orderByDesc('is_active')->orderBy('name')->get(),
            'editing' => $requestType,
        ]);
    }

    public function update(Request $request, TicketRequestType $requestType): RedirectResponse
    {
        $requestType->update($this->validated($request));

        return redirect()->route('tickets.catalogue.index')->with('status', "Saved “{$requestType->name}”.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:300'],
            'category' => ['required', Rule::in(array_keys(Ticket::CATEGORIES))],
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'fields' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['boolean'],
        ]);

        return [
            ...$data,
            'fields' => TicketRequestType::parseFields((string) ($data['fields'] ?? '')),
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
