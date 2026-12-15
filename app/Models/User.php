<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

#[Fillable(['name', 'username', 'email', 'job_title', 'started_on', 'department_id', 'manager_id', 'theme', 'email_preferences', 'password'])]
#[Hidden(['password', 'remember_token', 'calendar_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Theme choices on the settings page. */
    public const THEMES = ['system' => 'Match system', 'light' => 'Light', 'dark' => 'Dark'];

    /**
     * Usernames that would clash with top-level routes such as /ticket.
     */
    public const RESERVED_USERNAMES = ['ticket', 'favorites', 'actions', 'mentions', 'profile', 'settings', 'up', 'storage', 'css', 'js', 'login', 'logout', 'tags', 'email', 'files', 'my-files', 'workspace', 'workspace-files', 'ai', 'mcp', 'dashboard', 'materials', 'directory', 'visitors', 'shifts', 'calendar', 'training', 'incidents', 'maintenance', 'activity', 'buildings', 'work-orders', 'teams', 'patrols', 'access', 'utilities', 'suppliers', 'purchase-orders', 'shipments', 'reports', 'notifications'];

    /**
     * Always the people connection (MySQL by default), even when loaded through
     * a ticket: Eloquent otherwise reuses the parent model's connection.
     */
    public function getConnectionName(): ?string
    {
        return config('fortvale.connections.people');
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->username ??= static::uniqueUsernameFor($user->name);
        });
    }

    /**
     * A free username based on a person's name, such as "alex.morgan" or "alex.morgan2".
     */
    public static function uniqueUsernameFor(string $name): string
    {
        $base = rtrim(Str::limit(Str::slug($name, '.'), 26, ''), '.') ?: 'user';

        if (in_array($base, self::RESERVED_USERNAMES, true)) {
            $base .= '.user';
        }

        $username = $base;
        $suffix = 2;

        while (static::where('username', $username)->exists()) {
            $username = $base.$suffix++;
        }

        return $username;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_preferences' => 'array',
            'default_dashboard_id' => 'integer',
            'started_on' => 'date',
            'manager_id' => 'integer',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Emails are kept trimmed and in lowercase, so signing in and the "already
     * used" check don't depend on capitals.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => $value === null ? null : mb_strtolower(trim($value)));
    }

    /**
     * Whether this person may sign in (their account hasn't been deactivated).
     */
    public function isActive(): bool
    {
        return $this->deactivated_at === null;
    }

    /**
     * People whose accounts haven't been deactivated.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('deactivated_at');
    }

    /**
     * Turns the account off: they can't sign in, and remember-me cookies stop
     * working. Pages they have open sign them out on their next click.
     */
    public function deactivate(): void
    {
        $this->forceFill(['deactivated_at' => now(), 'remember_token' => Str::random(60)])->save();
    }

    public function reactivate(): void
    {
        $this->forceFill(['deactivated_at' => null])->save();
    }

    /** Automatic emails a person can turn off in Settings. */
    public const EMAIL_PREFERENCES = [
        'created' => 'A ticket is opened and assigned to me',
        'assigned' => 'A ticket is assigned to me',
        'replied' => 'Someone replies on my ticket',
        'status_changed' => 'The status of my ticket changes',
        'mentioned' => 'Someone mentions me (@username) on a ticket',
        'visitor_arrived' => 'A visitor I’m hosting signs in',
        'purchase_order_decided' => 'My purchase order is approved or rejected',
    ];

    /**
     * Whether this person wants an automatic email (on unless turned off).
     */
    public function wantsEmail(string $event): bool
    {
        return (bool) ($this->email_preferences[$event] ?? true);
    }

    /**
     * The person whose calendar subscription link carries this token. Only a
     * hash of the token is stored, like AI tokens.
     */
    public static function forCalendarToken(string $plain): ?self
    {
        return static::active()->where('calendar_token', hash('sha256', $plain))->first();
    }

    /**
     * Gives this person a new calendar subscription token, which stops the old
     * one working, and returns it in plain text (shown once).
     */
    public function newCalendarToken(): string
    {
        $plain = Str::random(48);
        $this->forceFill(['calendar_token' => hash('sha256', $plain)])->save();

        return $plain;
    }

    /**
     * Badges, keys and fobs issued to this person.
     *
     * @return HasMany<AccessCredential, $this>
     */
    public function accessCredentials(): HasMany
    {
        return $this->hasMany(AccessCredential::class);
    }

    /**
     * Who they report to.
     *
     * @return BelongsTo<User, $this>
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    /**
     * The people who report to them.
     *
     * @return HasMany<User, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(User::class, 'manager_id')->orderBy('name');
    }

    /**
     * Their most recent driving licence check.
     *
     * @return HasOne<DrivingLicenceCheck, $this>
     */
    public function lastDrivingLicenceCheck(): HasOne
    {
        return $this->hasOne(DrivingLicenceCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * Their most recent appraisal.
     *
     * @return HasOne<OneToOne, $this>
     */
    public function lastAppraisal(): HasOne
    {
        return $this->hasOne(OneToOne::class)->ofMany(['held_on' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'appraisal'));
    }

    /**
     * Their most recent meeting with their manager, one-to-one or appraisal.
     *
     * @return HasOne<OneToOne, $this>
     */
    public function lastMeeting(): HasOne
    {
        return $this->hasOne(OneToOne::class)->ofMany(['held_on' => 'max', 'id' => 'max']);
    }

    /**
     * Their most recent one-to-one (appraisals not included).
     *
     * @return HasOne<OneToOne, $this>
     */
    public function lastOneToOne(): HasOne
    {
        return $this->hasOne(OneToOne::class)->ofMany(['held_on' => 'max', 'id' => 'max'], fn ($query) => $query->where('kind', 'one_to_one'));
    }

    /**
     * Their probation, once HR have started one.
     *
     * @return HasOne<Probation, $this>
     */
    public function probation(): HasOne
    {
        return $this->hasOne(Probation::class);
    }

    /**
     * Their most recent right-to-work check.
     *
     * @return HasOne<RightToWorkCheck, $this>
     */
    public function lastRightToWorkCheck(): HasOne
    {
        return $this->hasOne(RightToWorkCheck::class)->ofMany(['checked_on' => 'max', 'id' => 'max']);
    }

    /**
     * Their personal emergency evacuation plan, if they need one.
     *
     * @return HasOne<EvacuationPlan, $this>
     */
    public function evacuationPlan(): HasOne
    {
        return $this->hasOne(EvacuationPlan::class);
    }

    /**
     * @return BelongsToMany<Team, $this>
     */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class)->orderBy('name');
    }

    /**
     * Each time this person completed a course.
     *
     * @return HasMany<TrainingRecord, $this>
     */
    public function trainingRecords(): HasMany
    {
        return $this->hasMany(TrainingRecord::class);
    }

    /**
     * Text this person saved to insert into ticket replies, by name.
     *
     * @return HasMany<SavedReply, $this>
     */
    public function savedReplies(): HasMany
    {
        return $this->hasMany(SavedReply::class)->orderBy('name');
    }

    /**
     * Ticket lists this person saved, in the order they were saved.
     *
     * @return HasMany<SavedTicketView, $this>
     */
    public function savedTicketViews(): HasMany
    {
        return $this->hasMany(SavedTicketView::class)->oldest('id');
    }

    /**
     * Dashboards this person made (personal and shared).
     *
     * @return HasMany<Dashboard, $this>
     */
    public function dashboards(): HasMany
    {
        return $this->hasMany(Dashboard::class)->orderBy('name');
    }

    /**
     * @return HasMany<Action, $this>
     */
    public function actions(): HasMany
    {
        return $this->hasMany(Action::class)->orderBy('name');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Tags given to this person directly (on top of their department's).
     *
     * @return BelongsToMany<Tag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /**
     * Every tag this person has: their own plus their department's.
     *
     * @return Collection<int, Tag>
     */
    public function allTags(): Collection
    {
        return $this->tags->concat($this->department?->tags ?? [])->unique('id')->sortBy('name')->values();
    }

    /** @var list<string>|null Worked out once per loaded person. */
    private ?array $permissionCache = null;

    /**
     * Everything this person may do ("page.ability"): the Everyone tag plus
     * their own and their department's tags.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->permissionCache ??= $this->permissionsWith(Tag::everyone());
    }

    /**
     * Works out each person's permissions with one look-up of the Everyone
     * tag, instead of one per person.
     *
     * @param  Collection<int, User>  $people
     * @return Collection<int, User>
     */
    public static function withPermissionsLoaded(Collection $people): Collection
    {
        $everyone = Tag::everyone();

        return $people->each(function (User $person) use ($everyone): void {
            $person->permissionCache ??= $person->permissionsWith($everyone);
        });
    }

    /**
     * @return list<string>
     */
    private function permissionsWith(?Tag $everyone): array
    {
        return $this->allTags()
            ->push($everyone)
            ->filter()
            ->flatMap(fn (Tag $tag): array => $tag->permissions ?? [])
            ->unique()
            ->values()
            ->all();
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Everyone with an active account who has the permission, through their
     * own tags, their department's or the Everyone tag.
     *
     * @return Collection<int, User>
     */
    public static function whoCan(string $permission): Collection
    {
        return static::withPermissionsLoaded(static::active()->with(['tags', 'department.tags'])->get())->filter(fn (User $user): bool => $user->hasPermission($permission))->values();
    }

    public function assignedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'assignee_id');
    }

    public function requestedTickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'requester_id');
    }

    public function initials(): string
    {
        return collect(explode(' ', $this->name))
            ->filter()
            ->map(fn (string $part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->take(2)
            ->implode('');
    }
}
