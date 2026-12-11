<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether one reader found an article helpful.
 */
#[Fillable(['kb_article_id', 'user_id', 'helpful'])]
class KbArticleVote extends Model
{
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kb_article_id' => 'integer', 'user_id' => 'integer', 'helpful' => 'boolean'];
    }
}
