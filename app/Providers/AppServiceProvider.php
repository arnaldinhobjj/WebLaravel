<?php

namespace App\Providers;

use App\Enums\TicketStatus;
use App\Http\Responses\PasskeyDeletedResponse;
use App\Http\Responses\PasskeyLoginResponse;
use App\Models\Announcement;
use App\Models\CorrectiveAction;
use App\Models\Incident;
use App\Models\Inspection;
use App\Models\KbArticle;
use App\Models\PolicyDocument;
use App\Models\Ticket;
use App\Models\TrainingCourse;
use App\Models\User;
use App\Services\Approvals;
use App\Services\Auth\MicrosoftProvider;
use App\Services\ExpiringSoon;
use App\Services\SafetyWeek;
use App\Services\Workspace;
use App\Support\CurrentUser;
use App\Support\Exports;
use App\Support\PagePermissions;
use App\Support\QrLabels;
use App\Support\RecycleBin;
use App\Support\Webhooks;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse as PasskeyDeletedResponseContract;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Passkeys;
use Laravel\Socialite\Facades\Socialite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('partials.pagination');

        // Recycle bin: a copy of every deleted record, to put back within 30 days.
        Event::listen('eloquent.deleting: *', fn (string $event, array $models) => RecycleBin::deleting($models[0]));
        Event::listen('eloquent.deleted: *', fn (string $event, array $models) => RecycleBin::deleted($models[0]));

        // Outgoing webhooks (Settings → Webhooks).
        Incident::created(fn (Incident $incident) => app(Webhooks::class)->incident('incident.reported', $incident));
        Incident::updated(function (Incident $incident): void {
            if ($incident->wasChanged('status') && $incident->status === 'closed') {
                app(Webhooks::class)->incident('incident.closed', $incident);
            }
        });
        // Finishing sets completed_at once; see InspectionController::update.
        Inspection::updated(function (Inspection $inspection): void {
            if ($inspection->wasChanged('completed_at') && $inspection->completed_at !== null && ($inspection->getPrevious()['completed_at'] ?? null) === null) {
                app(Webhooks::class)->inspectionFinished($inspection);
            }
        });
        Ticket::created(fn (Ticket $ticket) => app(Webhooks::class)->ticket('ticket.created', $ticket));
        Ticket::updated(function (Ticket $ticket): void {
            $done = [TicketStatus::Resolved->value, TicketStatus::Closed->value];
            if ($ticket->wasChanged('status') && in_array($ticket->status->value, $done, true) && ! in_array($ticket->getPrevious()['status'] ?? null, $done, true)) {
                app(Webhooks::class)->ticket('ticket.closed', $ticket);
            }
        });

        // Passkeys: only active accounts may sign in with one.
        Passkeys::authorizeLoginUsing(fn (Request $request, User $user): bool => $user->isActive());
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        $this->app->singleton(PasskeyDeletedResponseContract::class, PasskeyDeletedResponse::class);

        Socialite::extend('microsoft', fn () => Socialite::buildProvider(MicrosoftProvider::class, config('services.microsoft')));

        // People's AI apps using Fort Vale (MCP): 60 calls a minute per token.
        RateLimiter::for('ai-chat-skills', fn (Request $request) => Limit::perMinute(120)->by('ai-chat:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('api-token', fn (Request $request) => Limit::perMinute(120)->by('api-token:'.($request->attributes->get('api_token_id') ?? $request->ip())));
        RateLimiter::for('ai-mcp', fn (Request $request) => Limit::perMinute(60)->by('ai-token:'.($request->attributes->get('ai_token_id') ?? $request->ip())));

        // Every "page.ability" in PagePermissions is checked against the person's tags.
        Gate::before(fn (User $user, string $ability): ?bool => PagePermissions::exists($ability) ? $user->hasPermission($ability) : null);
        Gate::define('workspace', fn (User $user): bool => $user->hasPermission('files.view') || $user->hasPermission('my_files.view'));
        Gate::define('actions-page', fn (User $user): bool => $user->hasPermission('actions.view') || $user->hasPermission('shared_actions.view'));
        Gate::define('approvals', fn (User $user): bool => Approvals::appliesTo($user));
        Gate::define('corrective-actions', fn (User $user): bool => $user->hasPermission('incidents.view_all') || $user->hasPermission('risks.view') || $user->hasPermission('inspections.view') || CorrectiveAction::where('owner_id', $user->id)->exists());
        Gate::define('expiring-soon', fn (User $user): bool => ExpiringSoon::sourcesFor($user) !== []);
        Gate::define('safety-week', fn (User $user): bool => SafetyWeek::isVisibleTo($user));
        Gate::define('exports-page', fn (User $user): bool => Exports::for($user) !== []);
        Gate::define('quizzes', fn (User $user): bool => TrainingCourse::withQuiz()->exists());
        Gate::define('qr-labels', fn (User $user): bool => QrLabels::typesFor($user) !== []);
        Gate::define('tags-page', fn (User $user): bool => $user->hasPermission('tags.view') || $user->hasPermission('departments.view') || $user->hasPermission('people.view'));

        // Data every page's sidebar and title bar needs.
        View::composer('layouts.app', function ($view) {
            $me = CurrentUser::get();
            $badges = [
                'active_tickets' => Ticket::active()->visibleTo($me)->count(),
                'my_tickets' => Ticket::active()->where('assignee_id', $me->id)->count(),
                'approvals' => Approvals::count($me),
                'announcements' => $me->can('announcements.view') ? Announcement::unreadBy($me)->count() : 0,
                'policies' => $me->can('policies.view') ? PolicyDocument::toConfirmBy($me)->count() : 0,
            ];

            $helpArea = Workspace::helpAreaFor(request()->route()?->getName());

            $view->with([
                'currentUser' => $me,
                'helpArea' => $helpArea,
                'helpArticles' => $helpArea !== null && $me->can('knowledge_base.view')
                    ? KbArticle::published()->where('help_for', $helpArea['key'])->orderBy('title')->limit(5)->get(['id', 'title', 'summary'])
                    : collect(),
                'startTour' => $me->tour_completed_at === null,
                'openMentionCount' => count((new Workspace(session()->driver()))->openMentions()),
                'unreadNotificationCount' => $me->unreadNotifications()->count(),
                'navigation' => array_map(fn ($group) => $this->buildGroup($group, $badges), Workspace::NAVIGATION),
                'footerNavigation' => $this->buildGroup(Workspace::FOOTER_NAVIGATION, $badges),
            ]);
        });
    }

    /** Turns a navigation group from Workspace into links with URLs, active state and badges. */
    private function buildGroup(array $group, array $badges): array
    {
        $request = request();

        $group['items'] = array_values(array_filter(
            $group['items'],
            fn ($item): bool => ! isset($item['can']) || (bool) request()->user()?->can($item['can']),
        ));

        $items = array_map(function ($item) use ($request, $badges) {
            $item = is_string($item) ? ['label' => $item] : $item;
            $params = $item['params'] ?? [];
            $routeMatches = isset($item['route']) && $request->routeIs($item['active'] ?? $item['route']);
            $paramsMatch = collect($params)->every(fn ($value, $key) => $request->query($key) === $value);

            return [
                'label' => __($item['label']),
                'url' => isset($item['route']) ? route($item['route'], $params) : '#',
                'badge' => isset($item['badge']) ? ($badges[$item['badge']] ?: null) : null,
                // More specific links (with matching query parameters) win over plain ones.
                'score' => $routeMatches && $paramsMatch ? 1 + count($params) : 0,
            ];
        }, $group['items']);

        $best = max(array_column($items, 'score') ?: [0]);

        foreach ($items as &$item) {
            $item['active'] = $best > 0 && $item['score'] === $best;
        }

        $open = ($group['open'] ?? false) || collect($items)->contains('active', true);

        return ['label' => __($group['label']), 'open' => $open, 'items' => $items];
    }
}
