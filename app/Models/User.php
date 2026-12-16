<?php

namespace App\Models;

use App\Support\BellAreas;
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
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

#[Fillable(['name', 'username', 'email', 'job_title', 'started_on', 'department_id', 'manager_id', 'theme', 'locale', 'email_preferences', 'digest_frequency', 'bell_areas', 'password'])]
#[Hidden(['password', 'remember_token', 'calendar_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    /** Theme choices on the settings page. */
    public const THEMES = ['system' => 'Match system', 'light' => 'Light', 'dark' => 'Dark'];

    /**
     * Languages the menus and page frame come in, each named in itself.
     *
     * @var array<string, string>
     */
    public const LOCALES = ['en' => 'English', 'pl' => 'Polski', 'pt' => 'Português', 'es' => 'Español'];

    /**
     * Usernames that would clash with top-level routes such as /ticket.
     */
    public const RESERVED_USERNAMES = ['ticket', 'favorites', 'actions', 'mentions', 'profile', 'settings', 'up', 'storage', 'css', 'js', 'login', 'logout', 'tags', 'email', 'files', 'my-files', 'workspace', 'workspace-files', 'ai', 'mcp', 'dashboard', 'materials', 'directory', 'visitors', 'shifts', 'calendar', 'training', 'incidents', 'maintenance', 'activity', 'buildings', 'work-orders', 'teams', 'patrols', 'access', 'utilities', 'suppliers', 'purchase-orders', 'shipments', 'reports', 'notifications', 'forgot-password', 'reset-password', 'two-factor-challenge', 'invite', 'confirm-password', 'passkeys', 'user', 'scan'];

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
            'tour_completed_at' => 'datetime',
            'password' => 'hashed',
            'email_preferences' => 'array',
            'bell_areas' => 'array',
            'digest_sent_at' => 'datetime',
            'default_dashboard_id' => 'integer',
            'started_on' => 'date',
            'away_from' => 'date',
            'away_until' => 'date',
            'manager_id' => 'integer',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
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

    /**
     * Whether signing in also needs a code from an authenticator app.
     */
    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    /**
     * Turns two-step sign-in on with a confirmed secret, and returns the new
     * recovery codes to show once.
     *
     * @return list<string>
     */
    public function enableTwoFactor(string $secret, int $usedStep): array
    {
        $codes = self::newRecoveryCodes();
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn (string $code): string => hash('sha256', $code), $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $usedStep,
        ])->save();

        return $codes;
    }

    public function disableTwoFactor(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /**
     * Replaces the recovery codes, and returns the new ones to show once.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(): array
    {
        $codes = self::newRecoveryCodes();
        $this->forceFill(['two_factor_recovery_codes' => array_map(fn (string $code): string => hash('sha256', $code), $codes)])->save();

        return $codes;
    }

    /**
     * Uses up a recovery code if it is one of theirs.
     */
    public function useRecoveryCode(string $code): bool
    {
        $hash = hash('sha256', strtolower(preg_replace('/\s+/', '', $code)));

        // Locked, so two sign-ins at once can't both use the same code.
        return $this->getConnection()->transaction(function () use ($hash): bool {
            $fresh = static::whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $remaining = $fresh->two_factor_recovery_codes ?? [];
            $index = array_search($hash, $remaining, true);
            if ($index === false) {
                return false;
            }

            array_splice($remaining, $index, 1);
            $fresh->forceFill(['two_factor_recovery_codes' => $remaining])->save();
            $this->setRawAttributes($fresh->getAttributes(), true);

            return true;
        });
    }

    /**
     * Ten codes like "k3j9x-p2m7q", for when the phone is lost.
     *
     * @return list<string>
     */
    private static function newRecoveryCodes(): array
    {
        return array_map(fn (): string => strtolower(Str::random(5).'-'.Str::random(5)), range(1, 10));
    }

    public function reactivate(): void
    {
        $this->forceFill(['deactivated_at' => null])->save();
    }

    /** How often someone gets an email summary of their bell (notifications:digest, 07:30). */
    public const DIGEST_FREQUENCIES = ['off' => 'Don’t send one', 'daily' => 'Every morning', 'weekly' => 'Monday mornings'];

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
     * "bell", "email" (bell and email) or "off" for an area of BellAreas::all().
     */
    public function bellChoiceFor(string $area): string
    {
        $choice = $this->bell_areas[$area] ?? 'bell';

        return array_key_exists($choice, BellAreas::CHOICES) ? $choice : 'bell';
    }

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
     * Who decides their approvals while they're out of office.
     *
     * @return BelongsTo<User, $this>
     */
    public function deputy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deputy_id');
    }

    /**
     * Approval rights a deputy holds while the person is away. Only "approve"
     * rights: nothing that lets the deputy edit or see more than decisions need.
     */
    public const DELEGABLE_PERMISSIONS = [
        'purchase_orders.approve', 'invoices.approve', 'leave.approve', 'work_permits.approve',
        'overtime.approve', 'expenses.approve', 'timesheets.approve',
    ];

    /**
     * Active people who are out of office today and have named a deputy.
     */
    public function scopeAwayToday(Builder $query): void
    {
        $query->whereNull('deactivated_at')->whereNotNull('deputy_id')
            ->whereDate('away_from', '<=', today())->whereDate('away_until', '>=', today());
    }

    public function isAwayToday(): bool
    {
        return $this->deputy_id !== null && $this->away_from !== null && $this->away_until !== null
            && today()->betweenIncluded($this->away_from, $this->away_until);
    }

    /** @var Collection<int, User>|null */
    private ?Collection $coveringCache = null;

    /**
     * The people whose approvals this person is deciding today.
     *
     * @return Collection<int, User>
     */
    public function coveringFor(): Collection
    {
        return $this->coveringCache ??= static::awayToday()->where('deputy_id', $this->id)->with(['tags', 'department.tags'])->orderBy('name')->get();
    }

    /**
     * Whose team this person decides for as a manager: their own, plus that of
     * any manager away today who named them as deputy.
     *
     * @return list<int>
     */
    public function managerIdsCovered(): array
    {
        return array_map('intval', [$this->id, ...$this->coveringFor()->modelKeys()]);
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
     * their own and their department's tags, plus the approval rights of
     * anyone out of office today who named them as deputy.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return $this->permissionCache ??= $this->permissionsWith(Tag::everyone(), $this->coveringFor());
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
        $away = static::awayToday()->with(['tags', 'department.tags'])->get()->groupBy('deputy_id');

        return $people->each(function (User $person) use ($everyone, $away): void {
            $person->coveringCache ??= $away->get($person->id, new Collection)->values();
            $person->permissionCache ??= $person->permissionsWith($everyone, $person->coveringCache);
        });
    }

    /**
     * @param  Collection<int, User>  $covering  People away today whose approvals this person decides.
     * @return list<string>
     */
    private function permissionsWith(?Tag $everyone, Collection $covering): array
    {
        $own = $this->allTags()
            ->push($everyone)
            ->filter()
            ->flatMap(fn (Tag $tag): array => $tag->permissions ?? [])
            ->unique()
            ->values()
            ->all();

        // Only the away person's own rights pass on: a deputy can't hand on what they were handed.
        $delegated = $covering->flatMap(fn (User $away): array => array_intersect($away->permissionsWith($everyone, new Collection), self::DELEGABLE_PERMISSIONS));

        return array_values(array_unique([...$own, ...$delegated]));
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
