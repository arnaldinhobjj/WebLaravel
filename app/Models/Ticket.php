<?php

namespace App\Models;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketChanged;
use App\Support\Like;
use App\Support\TicketAssignment;
use App\Support\TicketTargets;
use Database\Factories\TicketFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ticket extends Model
{
    /** @use HasFactory<TicketFactory> */
    use HasFactory;

    public const CATEGORIES = [
        'it' => 'IT & printers',
        'quality' => 'Quality',
        'nuclear' => 'Nuclear',
        'dispatch' => 'Dispatch',
        'cctv' => 'CCTV',
        'health' => 'Health',
        'facilities' => 'Facilities',
        'general' => 'General',
    ];

    /** The requester's verdict on a resolved ticket. */
    public const SATISFACTION = [
        'good' => 'Good',
        'poor' => 'Poor',
    ];

    /** How long after posting a reply its author may still change it, in minutes. */
    public const REPLY_EDIT_MINUTES = 15;

    protected $fillable = ['subject', 'description', 'status', 'priority', 'category', 'requester_id', 'assignee_id', 'due_on', 'waiting_until', 'request_type_id'];

    protected $attributes = [
        'status' => 'open',
        'priority' => 'normal',
    ];

    /**
     * New tickets, and tickets whose priority changes, get response targets for their priority.
     */
    protected static function booted(): void
    {
        static::saving(function (Ticket $ticket): void {
            if (! $ticket->exists || $ticket->isDirty('priority')) {
                TicketTargets::stamp($ticket);
            }
        });
    }

    /**
     * Tickets live on their own connection (Oracle by default), see config/fortvale.php.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.tickets');
    }

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'priority' => TicketPriority::class,
            'resolved_at' => 'datetime',
            'due_on' => 'date',
            'waiting_until' => 'date',
            'first_replied_at' => 'datetime',
            'rated_at' => 'datetime',
            'respond_by' => 'datetime',
            'resolve_by' => 'datetime',
            // Oracle's driver returns numbers as strings; keep ids comparable everywhere.
            'requester_id' => 'integer',
            'assignee_id' => 'integer',
            'duplicate_of_id' => 'integer',
            'request_type_id' => 'integer',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /** The ticket this one was closed as a duplicate of. */
    public function duplicateOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    /** Tickets closed as duplicates of this one. */
    public function duplicates(): HasMany
    {
        return $this->hasMany(self::class, 'duplicate_of_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->oldest()->oldest('id');
    }

    /** People following this ticket, who get its reply and status emails. */
    public function followers(): HasMany
    {
        return $this->hasMany(TicketFollower::class);
    }

    /** Time logged on this ticket. Unordered, so it also works inside withSum on Oracle. */
    public function timeEntries(): HasMany
    {
        return $this->hasMany(TicketTimeEntry::class);
    }

    public function isFollowedBy(User $person): bool
    {
        return $this->followers()->where('user_id', $person->id)->exists();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketActivity::class)->where('type', 'comment');
    }

    /**
     * Tickets linked to this one as related, either way round, that a person
     * may see.
     *
     * @return Builder<Ticket>
     */
    public function relatedTicketsFor(User $person): Builder
    {
        $links = TicketLink::query();

        return self::query()
            ->visibleTo($person)
            ->where(fn (Builder $query) => $query
                ->whereIn('id', (clone $links)->where('ticket_id', $this->id)->select('related_id'))
                ->orWhereIn('id', (clone $links)->where('related_id', $this->id)->select('ticket_id')))
            ->orderBy('id');
    }

    public function isRelatedTo(self $other): bool
    {
        [$low, $high] = TicketLink::pair($this, $other);

        return TicketLink::where('ticket_id', $low)->where('related_id', $high)->exists();
    }

    public function satisfactionLabel(): ?string
    {
        return self::SATISFACTION[$this->satisfaction] ?? null;
    }

    /** The requester may rate a ticket once it is resolved or closed (not a duplicate). */
    public function canBeRatedBy(User $person): bool
    {
        return $this->requester_id === $person->id && ! $this->status->isActive() && $this->duplicate_of_id === null;
    }

    /**
     * Records the requester's rating (replacing an earlier one) and notes it on
     * the timeline.
     */
    public function rate(string $satisfaction, ?string $note, User $requester): void
    {
        $this->getConnection()->transaction(function () use ($satisfaction, $note, $requester) {
            $this->forceFill(['satisfaction' => $satisfaction, 'satisfaction_note' => $note, 'rated_at' => now()])->save();
            $this->activities()->create(['type' => 'rated', 'user_id' => $requester->id, 'to_label' => self::SATISFACTION[$satisfaction]]);
        });
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'General';
    }

    /** Still being worked on and past its due date. */
    public function isOverdue(): bool
    {
        return $this->due_on !== null && $this->status->isActive() && $this->due_on->lt(today());
    }

    /** Still being worked on and due today. */
    public function isDueToday(): bool
    {
        return $this->due_on !== null && $this->status->isActive() && $this->due_on->isSameDay(today());
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereIn('status', array_map(fn ($s) => $s->value, TicketStatus::active()));
    }

    /**
     * Tickets a person may see: the ones they opened or are assigned to, or
     * every ticket with the "see every ticket" permission.
     */
    public function scopeVisibleTo(Builder $query, User $person): void
    {
        if ($person->hasPermission('tickets.view_all')) {
            return;
        }

        $query->where(fn (Builder $q) => $q->where('requester_id', $person->id)->orWhere('assignee_id', $person->id));
    }

    /**
     * The filters of the ticket list (and of ticket table widgets, which link
     * to that list): q, priority, category, assignee, requester, following
     * (me), due (overdue, today, week, none), replied (none: nobody but the
     * requester has replied yet) and resolved_within. Unknown or invalid
     * values are ignored.
     *
     * @param  Builder<Ticket>  $query
     * @param  array<string, mixed>  $filters
     */
    public function scopeFilteredBy(Builder $query, array $filters, User $me): void
    {
        $resolvedWithin = filter_var($filters['resolved_within'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if ($resolvedWithin !== false) {
            $query->where('resolved_at', '>=', now()->subDays($resolvedWithin));
        }

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $term = ltrim($search, '#');
            $query->where(function (Builder $q) use ($search, $term) {
                // LOWER on both sides: Oracle compares case-sensitively, MySQL doesn't.
                $pattern = Like::contains(mb_strtolower($search));
                $q->whereRaw('lower(subject) like ? escape \'!\'', [$pattern])
                    ->orWhereRaw('lower(description) like ? escape \'!\'', [$pattern]);
                if (ctype_digit($term)) {
                    $q->orWhere('id', (int) $term);
                }
            });
        }

        if ($priority = TicketPriority::tryFrom((string) ($filters['priority'] ?? ''))) {
            $query->where('priority', $priority);
        }

        if (isset(self::CATEGORIES[(string) ($filters['category'] ?? '')])) {
            $query->where('category', $filters['category']);
        }

        match ((string) ($filters['assignee'] ?? '')) {
            '' => null,
            'me' => $query->where('assignee_id', $me->id),
            'unassigned' => $query->whereNull('assignee_id'),
            default => $query->where('assignee_id', (int) $filters['assignee']),
        };

        if (($filters['requester'] ?? null) === 'me') {
            $query->where('requester_id', $me->id);
        }

        if (($filters['following'] ?? null) === 'me') {
            $query->whereIn('id', TicketFollower::where('user_id', $me->id)->select('ticket_id'));
        }

        if (($filters['replied'] ?? null) === 'none') {
            $query->whereNull('first_replied_at');
        }

        // Missed or about to miss a response target.
        if (($filters['targets'] ?? null) === 'overdue') {
            $query->active()->where(fn (Builder $late) => $late
                ->where(fn (Builder $reply) => $reply->whereNull('first_replied_at')->where('respond_by', '<', now()))
                ->orWhere('resolve_by', '<', now()));
        }

        match ((string) ($filters['due'] ?? '')) {
            'overdue' => $query->active()->where('due_on', '<', today()),
            'today' => $query->active()->where('due_on', today()),
            'week' => $query->active()->whereBetween('due_on', [today(), today()->addDays(7)]),
            'none' => $query->whereNull('due_on'),
            default => null,
        };
    }

    /**
     * The status tabs of the ticket list: "active" (open, in progress,
     * waiting), "all", or one status.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeInStatusTab(Builder $query, string $tab): void
    {
        if ($tab === 'active') {
            $query->active();
        } elseif ($status = TicketStatus::tryFrom($tab)) {
            $query->where('status', $status);
        }
    }

    /**
     * The sort orders of the ticket list: updated (default), priority, due
     * (soonest first, tickets without a due date last), newest, oldest.
     *
     * @param  Builder<Ticket>  $query
     */
    public function scopeSortedBy(Builder $query, string $sort): void
    {
        match ($sort) {
            'priority' => $query
                ->orderByRaw("case priority when 'urgent' then 4 when 'high' then 3 when 'normal' then 2 else 1 end desc")
                ->latest('updated_at'),
            'due' => $query
                ->orderByRaw('case when due_on is null then 1 else 0 end')
                ->oldest('due_on')
                ->latest('updated_at'),
            'newest' => $query->latest('created_at')->latest('id'),
            'oldest' => $query->oldest('created_at')->oldest('id'),
            default => $query->latest('updated_at')->latest('id'),
        };
    }

    public function isVisibleTo(User $person): bool
    {
        return $person->hasPermission('tickets.view_all')
            || $this->requester_id === $person->id
            || $this->assignee_id === $person->id;
    }

    /** Creates a ticket and records who opened it. */
    public static function open(array $attributes, User $requester): self
    {
        // Nobody chosen: an assignment rule (request form, subject word or category) may pick someone.
        $automatic = empty($attributes['assignee_id']) ? TicketAssignment::pickFor($attributes) : null;
        if ($automatic !== null && $automatic['person']->id !== $requester->id) {
            $attributes['assignee_id'] = $automatic['person']->id;
        } else {
            $automatic = null;
        }

        $ticket = (new self)->getConnection()->transaction(function () use ($attributes, $requester, $automatic) {
            $ticket = self::create($attributes + ['requester_id' => $requester->id]);
            $ticket->activities()->create(['type' => 'created', 'user_id' => $requester->id]);
            if ($automatic !== null) {
                $ticket->activities()->create(['type' => 'auto_assigned', 'user_id' => null, 'from_label' => $automatic['rule'], 'to_label' => $automatic['person']->name]);
            }

            return $ticket;
        });

        TicketChanged::dispatch($ticket, 'created', $requester);

        return $ticket;
    }

    /**
     * Applies changes to status, priority, assignee, category and due date, logging each
     * change to the activity timeline. Returns the number of fields changed.
     */
    public function applyChanges(array $changes, User $actor): int
    {
        $events = [];

        $changed = $this->getConnection()->transaction(function () use ($changes, $actor, &$events) {
            $changed = 0;

            foreach (['status', 'priority', 'assignee_id', 'category', 'due_on', 'waiting_until'] as $field) {
                if (! array_key_exists($field, $changes)) {
                    continue;
                }

                $old = $this->{$field};
                $this->{$field} = $changes[$field];

                if (! $this->isDirty($field)) {
                    continue;
                }

                [$type, $from, $to] = match ($field) {
                    'status' => ['status', $old?->label(), $this->status->label()],
                    'priority' => ['priority', $old?->label(), $this->priority->label()],
                    'assignee_id' => ['assignee', User::find($old)?->name, User::find($this->assignee_id)?->name],
                    'category' => ['category', self::CATEGORIES[$old] ?? null, $this->categoryLabel()],
                    'due_on' => ['due', $old?->format('j M Y'), $this->due_on?->format('j M Y')],
                    'waiting_until' => ['waiting_until', $old?->format('j M Y'), $this->waiting_until?->format('j M Y')],
                };

                $this->activities()->create(['type' => $type, 'user_id' => $actor->id, 'from_label' => $from, 'to_label' => $to]);
                $changed++;

                if ($type === 'status') {
                    $events[] = 'status_changed';
                } elseif ($type === 'assignee' && $this->assignee_id !== null) {
                    $events[] = 'assigned';
                }
            }

            if ($this->isDirty('status')) {
                // Resolving (again) starts the auto-close wait from now; closing keeps the resolved time.
                $this->resolved_at = match (true) {
                    $this->status->isActive() => null,
                    $this->status === TicketStatus::Resolved => now(),
                    default => $this->resolved_at ?? now(),
                };
            }

            // Only a waiting ticket waits until a date.
            if ($this->status !== TicketStatus::Waiting && $this->waiting_until !== null) {
                $this->waiting_until = null;
            }

            // Reopening a duplicate means it wasn't one after all.
            if ($this->isDirty('status') && $this->status->isActive() && $this->duplicate_of_id !== null) {
                $this->activities()->create(['type' => 'duplicate_removed', 'user_id' => $actor->id, 'from_label' => '#'.$this->duplicate_of_id]);
                $this->duplicate_of_id = null;
            }

            $this->save();

            return $changed;
        });

        foreach ($events as $event) {
            TicketChanged::dispatch($this, $event, $actor);
        }

        // People whose tickets were merged into this one hear when it is resolved.
        if (in_array('status_changed', $events, true) && $this->status === TicketStatus::Resolved) {
            foreach ($this->duplicates()->get() as $duplicate) {
                $duplicate->addComment("#{$this->id}, the ticket this one was merged into, is now resolved. If you still need help, open a new ticket and mention #{$this->id}.", $actor, reopen: false);
            }
        }

        return $changed;
    }

    /**
     * Merges this ticket into another: closes it as a duplicate, noting it on both
     * timelines. The caller checks that both exist, differ and may be seen.
     */
    public function markAsDuplicateOf(self $original, User $actor): void
    {
        $this->getConnection()->transaction(function () use ($original, $actor) {
            $this->duplicate_of_id = $original->id;
            $this->save();
            $this->activities()->create(['type' => 'duplicate', 'user_id' => $actor->id, 'to_label' => '#'.$original->id]);
            $original->activities()->create(['type' => 'duplicate_added', 'user_id' => $actor->id, 'to_label' => '#'.$this->id]);
            // What the duplicate said goes to the original as a note, so nothing is lost in the merge.
            $original->activities()->create([
                'type' => 'note',
                'user_id' => $actor->id,
                'body' => mb_substr("Merged from #{$this->id} ({$this->requester?->name}): {$this->subject}\n\n{$this->description}", 0, 10000),
            ]);
            $original->touch();
        });

        $this->applyChanges(['status' => TicketStatus::Closed->value], $actor);
    }

    /** Undoes markAsDuplicateOf: the link goes and the ticket opens again. */
    public function unmarkAsDuplicate(User $actor): void
    {
        $original = $this->duplicate_of_id;
        if ($original === null) {
            return;
        }

        $this->getConnection()->transaction(function () use ($original, $actor) {
            $this->duplicate_of_id = null;
            $this->save();
            $this->activities()->create(['type' => 'duplicate_removed', 'user_id' => $actor->id, 'from_label' => '#'.$original]);
        });

        $this->applyChanges(['status' => TicketStatus::Open->value], $actor);
    }

    /**
     * Posts a reply. The first reply by someone other than the requester is
     * remembered as the first response; a reply by the requester on a
     * resolved or waiting ticket opens it again unless $reopen is false (for
     * a reply that sets the status itself).
     */
    public function addComment(string $body, User $author, bool $reopen = true): TicketActivity
    {
        $comment = $this->activities()->create(['type' => 'comment', 'user_id' => $author->id, 'body' => $body]);
        $this->touch();

        if ($this->first_replied_at === null && $author->id !== $this->requester_id) {
            // Guarded, so two replies at once can't both claim to be the first.
            self::whereKey($this->id)->whereNull('first_replied_at')->update(['first_replied_at' => $comment->created_at]);
            $this->first_replied_at = $comment->created_at;
            $this->syncOriginalAttribute('first_replied_at');
        }

        if ($reopen && $author->id === $this->requester_id) {
            $this->getConnection()->transaction(function () use ($author) {
                // Read the ticket again under a lock, so one closed meanwhile stays closed and a
                // reopened one loses the resolved and waiting dates it has now, not the ones loaded earlier.
                $current = self::whereKey($this->id)->lockForUpdate()->first();
                if ($current !== null && in_array($current->status, [TicketStatus::Resolved, TicketStatus::Waiting], true)) {
                    $this->setRawAttributes($current->getAttributes(), true);
                    $this->applyChanges(['status' => TicketStatus::Open->value], $author);
                }
            });
        }

        // People @mentioned follow the ticket from now on.
        foreach (TicketActivity::mentionedPeople($body, $this, $author) as $person) {
            TicketFollower::firstOrCreate(['ticket_id' => $this->id, 'user_id' => $person->id]);
        }

        TicketChanged::dispatch($this, 'replied', $author);

        return $comment;
    }

    /**
     * Posts an internal note: only people who edit tickets see it, it is not
     * a reply (no reply emails, no ticket actions, no first response), and
     * only @mentioned people who edit tickets are brought in.
     */
    public function addNote(string $body, User $author): TicketActivity
    {
        $note = $this->activities()->create(['type' => 'note', 'user_id' => $author->id, 'body' => $body]);
        $this->touch();

        foreach (TicketActivity::mentionedPeople($body, $this, $author) as $person) {
            if ($person->can('tickets.edit')) {
                TicketFollower::firstOrCreate(['ticket_id' => $this->id, 'user_id' => $person->id]);
            }
        }

        TicketChanged::dispatch($this, 'noted', $author);

        return $note;
    }

    /**
     * Changes the status without a person behind it (the daily housekeeping
     * run), if it is still what was expected. Logged on the timeline as
     * $type; no emails or ticket actions follow. Returns whether it changed.
     */
    public function changeStatusAutomatically(TicketStatus $from, TicketStatus $to, string $type): bool
    {
        return $this->getConnection()->transaction(function () use ($from, $to, $type) {
            $changes = ['status' => $to->value, 'updated_at' => now()];
            if ($to === TicketStatus::Open) {
                $changes += ['resolved_at' => null, 'waiting_until' => null];
            }

            if (self::whereKey($this->id)->where('status', $from->value)->update($changes) === 0) {
                return false;
            }

            $this->activities()->create(['type' => $type, 'user_id' => null, 'from_label' => $from->label(), 'to_label' => $to->label()]);

            return true;
        });
    }
}
