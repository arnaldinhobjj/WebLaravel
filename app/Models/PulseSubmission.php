<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who has answered the pulse which week. Kept apart from the answers, with
 * no link between them, so it stops second answers without naming anyone.
 */
#[Fillable(['user_id', 'week_start'])]
class PulseSubmission extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'user_id';

    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['week_start' => 'date'];
    }
}
