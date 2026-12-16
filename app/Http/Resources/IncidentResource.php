<?php

namespace App\Http\Resources;

use App\Models\Incident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Incident
 */
class IncidentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'severity' => $this->severity,
            'status' => $this->status,
            'location' => $this->location,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'description' => $this->description,
            'outcome' => $this->outcome,
            'closed_at' => $this->closed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'url' => route('incidents.show', $this->resource),
        ];
    }
}
