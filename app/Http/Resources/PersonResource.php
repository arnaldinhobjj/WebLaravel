<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Someone in the directory: what any colleague can see about them.
 *
 * @mixin User
 */
class PersonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'job_title' => $this->job_title,
            'department' => $this->department?->name,
            'manager_id' => $this->manager_id,
        ];
    }
}
