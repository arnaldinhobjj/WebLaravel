<?php

namespace App\Models;

use Database\Factories\SavedReplyFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Text someone saved to insert into ticket replies. Placeholders such as
 * {requester} are filled in for the ticket being answered.
 */
class SavedReply extends Model
{
    /** @use HasFactory<SavedReplyFactory> */
    use HasFactory;

    /** How many replies one person can save. */
    public const MAX_PER_PERSON = 50;

    /** The placeholders a saved reply can use, with what they stand for. */
    public const PLACEHOLDERS = [
        '{requester}' => 'the requester’s name',
        '{assignee}' => 'the assignee’s name',
        '{ticket}' => 'the ticket number, such as #37941',
        '{subject}' => 'the ticket’s subject',
        '{me}' => 'your name',
    ];

    protected $fillable = ['name', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The reply's text with its placeholders filled in for a ticket. */
    public function bodyFor(Ticket $ticket, User $me): string
    {
        return strtr($this->body, [
            '{requester}' => (string) $ticket->requester?->name,
            '{assignee}' => $ticket->assignee?->name ?? 'the team',
            '{ticket}' => '#'.$ticket->id,
            '{subject}' => $ticket->subject,
            '{me}' => $me->name,
        ]);
    }
}
