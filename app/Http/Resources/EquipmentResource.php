<?php

namespace App\Http\Resources;

use App\Models\Equipment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Equipment
 */
class EquipmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'asset_tag' => $this->asset_tag,
            'name' => $this->name,
            'category' => $this->category,
            'status' => $this->status,
            'serial' => $this->serial,
            'location' => $this->location,
            'assigned_to' => $this->assignedTo?->only(['id', 'name']),
            'purchased_on' => $this->purchased_on?->toDateString(),
            'warranty_ends_on' => $this->warranty_ends_on?->toDateString(),
            'url' => route('equipment.show', $this->resource),
        ];
    }
}
