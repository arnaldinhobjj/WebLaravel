<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TicketActivity extends Model
{
    protected $fillable = ['type', 'user_id', 'body', 'from_label', 'to_label', 'edited_at'];

    /** Timeline entries made by the daily housekeeping run rather than a person. */
    public const AUTOMATIC = ['auto_closed', 'wait_over', 'auto_assigned'];

    /** Timeline entries only people who edit tickets see: internal notes and the requester's rating. */
    public const EDITORS_ONLY = ['note', 'rated'];

    /**
     * Stored next to its ticket, see config/fortvale.php.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    /**
     * Oracle's driver returns numbers as strings; keep ids comparable everywhere.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ticket_id' => 'integer',
            'user_id' => 'integer',
            'edited_at' => 'datetime',
        ];
    }

    /**
     * Leaves out internal notes for people who don't edit tickets.
     *
     * @param  Builder<TicketActivity>  $query
     */
    public function scopeVisibleTo(Builder $query, User $person): void
    {
        if (! $person->can('tickets.edit')) {
            $query->whereNotIn('type', self::EDITORS_ONLY);
        }
    }

    public function isVisibleTo(User $person): bool
    {
        return ! in_array($this->type, self::EDITORS_ONLY, true) || $person->can('tickets.edit');
    }

    /** A reply or an internal note: written text, shown as a card. */
    public function isWritten(): bool
    {
        return in_array($this->type, ['comment', 'note'], true);
    }

    /** Its author may still change a reply or note for a few minutes after posting it. */
    public function isEditableBy(User $person): bool
    {
        return $this->isWritten()
            && $this->user_id === $person->id
            && $this->created_at !== null
            && $this->created_at->gt(now()->subMinutes(Ticket::REPLY_EDIT_MINUTES));
    }

    /** Who did it, as shown on the timeline. */
    public function actorName(): string
    {
        return in_array($this->type, self::AUTOMATIC, true) ? 'Fort Vale' : ($this->user?->name ?? 'Someone');
    }

    /**
     * The usernames @mentioned in a reply, lower-cased, at most 20.
     *
     * @return list<string>
     */
    public static function mentionedUsernames(string $body): array
    {
        preg_match_all(self::MENTION, $body, $matches);

        return array_slice(array_values(array_unique(array_map('strtolower', $matches[1]))), 0, 20);
    }

    /**
     * The people @mentioned in a reply who may see its ticket, except its author.
     *
     * @return list<User>
     */
    public static function mentionedPeople(string $body, Ticket $ticket, User $author): array
    {
        $usernames = self::mentionedUsernames($body);
        if ($usernames === []) {
            return [];
        }

        return User::whereIn('username', $usernames)->get()
            ->reject(fn (User $person): bool => $person->is($author) || ! $person->can('tickets.view') || ! $ticket->isVisibleTo($person))
            ->values()
            ->all();
    }

    /**
     * The reply as HTML: escaped, line breaks kept, and @mentions of real
     * people highlighted.
     *
     * @param  array<string, string>  $names  usernames mapped to names, for the hover text
     */
    public function bodyHtml(array $names = []): string
    {
        $html = nl2br(e((string) $this->body));

        return (string) preg_replace_callback(self::MENTION, function (array $match) use ($names): string {
            $name = $names[strtolower($match[1])] ?? null;

            return $name === null ? $match[0] : '<span class="user-mention" title="'.e($name).'">@'.$match[1].'</span>';
        }, $html);
    }

    /** "@username", not part of an email address or a longer word. */
    private const MENTION = '/(?<![A-Za-z0-9._@-])@([a-z0-9]+(?:[._-][a-z0-9]+)*)/i';

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** One-line description for non-comment events in the timeline. */
    public function summary(): string
    {
        return match ($this->type) {
            'created' => 'opened this ticket',
            'status' => "changed the status from {$this->from_label} to {$this->to_label}",
            'priority' => "changed the priority from {$this->from_label} to {$this->to_label}",
            'assignee' => match (true) {
                $this->to_label === null => 'unassigned '.($this->from_label ?? 'the ticket'),
                $this->from_label === null => "assigned this to {$this->to_label}",
                default => "reassigned this from {$this->from_label} to {$this->to_label}",
            },
            'category' => "moved this to {$this->to_label}",
            'duplicate' => "closed this as a duplicate of {$this->to_label}",
            'duplicate_removed' => "marked this as not a duplicate of {$this->from_label}",
            'duplicate_added' => "closed {$this->to_label} as a duplicate of this ticket",
            'due' => match (true) {
                $this->to_label === null => "removed the due date ({$this->from_label})",
                $this->from_label === null => "set the due date to {$this->to_label}",
                default => "moved the due date from {$this->from_label} to {$this->to_label}",
            },
            'waiting_until' => match (true) {
                $this->to_label === null => "stopped waiting until {$this->from_label}",
                $this->from_label === null => "set it to wait until {$this->to_label}",
                default => "moved the waiting date from {$this->from_label} to {$this->to_label}",
            },
            'rated' => "rated the help {$this->to_label}",
            'linked' => "linked this to {$this->to_label}",
            'unlinked' => "removed the link to {$this->from_label}",
            'auto_closed' => 'closed this automatically, as it stayed resolved with no reply',
            'auto_assigned' => "assigned this to {$this->to_label} by the {$this->from_label} rule",
            'wait_over' => 'reopened this, as the date it was waiting for has come',
            'note' => 'added an internal note',
            'comment' => 'replied',
            default => 'updated this ticket',
        };
    }
}
