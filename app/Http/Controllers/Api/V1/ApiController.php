<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\EquipmentResource;
use App\Http\Resources\IncidentResource;
use App\Http\Resources\PersonResource;
use App\Http\Resources\TicketResource;
use App\Models\Equipment;
use App\Models\Incident;
use App\Models\Ticket;
use App\Models\User;
use App\Support\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * The read-only API, version 1. Each list is paged (?page=, ?per_page= up to
 * 100), newest first, and holds only what the token's owner could see on
 * the page itself.
 */
class ApiController extends Controller
{
    public const MAX_PER_PAGE = 100;

    public function me(): JsonResponse
    {
        $me = CurrentUser::get();

        return response()->json(['data' => [...(new PersonResource($me->load('department')))->resolve(), 'permissions' => array_values($me->permissions())]]);
    }

    public function tickets(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('tickets.view');
        $tickets = Ticket::query()->visibleTo(CurrentUser::get())->with(['requester:id,name', 'assignee:id,name'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->query('status')))
            ->orderByDesc('id')->paginate($this->perPage($request))->withQueryString();

        return TicketResource::collection($tickets);
    }

    public function ticket(int $ticket): TicketResource
    {
        Gate::authorize('tickets.view');

        return new TicketResource(Ticket::query()->visibleTo(CurrentUser::get())->with(['requester:id,name', 'assignee:id,name'])->findOrFail($ticket));
    }

    public function incidents(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('incidents.view');
        $incidents = Incident::visibleTo(CurrentUser::get())
            ->when($request->filled('status'), fn ($query) => $query->where('status', (string) $request->query('status')))
            ->orderByDesc('occurred_at')->orderByDesc('id')->paginate($this->perPage($request))->withQueryString();

        return IncidentResource::collection($incidents);
    }

    public function incident(int $incident): IncidentResource
    {
        Gate::authorize('incidents.view');

        return new IncidentResource(Incident::visibleTo(CurrentUser::get())->findOrFail($incident));
    }

    public function equipment(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('equipment.view');
        $equipment = Equipment::with('assignedTo:id,name')->orderBy('asset_tag')->paginate($this->perPage($request))->withQueryString();

        return EquipmentResource::collection($equipment);
    }

    public function people(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('directory.view');
        $people = User::active()->with('department:id,name')->orderBy('name')->orderBy('id')->paginate($this->perPage($request))->withQueryString();

        return PersonResource::collection($people);
    }

    private function perPage(Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, (int) $request->query('per_page', '25')));
    }
}
