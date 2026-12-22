<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\Visitor;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use App\Support\Csv;
use App\Support\CurrentUser;
use App\Support\Webhooks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

use function Illuminate\Support\defer;

/**
 * The visitor log: register expected visitors, sign them in at reception
 * (their host gets an email) and out again.
 */
class VisitorController extends Controller
{
    /** Visits per page on the longer tabs. */
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $view = array_key_exists($tab = (string) $request->string('view'), Visitor::VIEWS) ? $tab : 'today';
        $term = trim((string) $request->string('q'));

        $query = $this->visits($view, $term)->with(['host', 'registeredBy']);

        $visitors = match ($view) {
            // A day's visits are few: on site first, then who is still expected, then who has left.
            'today' => $query->get()->sortBy(fn (Visitor $visitor): string => match (true) {
                $visitor->isOnSite() => '0'.$visitor->arrived_at->format('YmdHis'),
                $visitor->isExpected() => '1'.($visitor->expected_at?->format('YmdHis') ?? '99999999999999'),
                default => '2'.(99999999999999 - (int) $visitor->left_at->format('YmdHis')),
            })->values(),
            'on_site' => $query->orderByDesc('arrived_at')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
            'expected' => $query->orderBy('expected_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString(),
            default => $query->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString(),
        };

        return view('visitors.index', [
            'visitors' => $visitors,
            'view' => $view,
            'term' => $term,
            'counts' => collect(Visitor::VIEWS)->map(fn (string $label, string $tab): int => Visitor::forView($tab)->count()),
            'hosts' => User::orderBy('name')->get(['id', 'name']),
            'me' => CurrentUser::get(),
        ]);
    }

    /**
     * The visits of a tab as a spreadsheet (CSV).
     */
    public function export(Request $request): StreamedResponse
    {
        $view = array_key_exists($tab = (string) $request->string('view'), Visitor::VIEWS) ? $tab : 'all';
        $visits = $this->visits($view, trim((string) $request->string('q')))->with(['host', 'registeredBy'])->orderBy('id');

        return response()->streamDownload(function () use ($visits) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Visitor', 'Company', 'Host', 'Purpose', 'Badge', 'Expected', 'Arrived', 'Left', 'Registered by'], escape: '');
            $visits->chunk(500, function (Collection $chunk) use ($out) {
                foreach ($chunk as $visitor) {
                    fputcsv($out, array_map(Csv::safe(...), [
                        $visitor->name,
                        $visitor->company,
                        $visitor->host?->name,
                        $visitor->purpose,
                        $visitor->badge,
                        $visitor->expected_at?->format('Y-m-d H:i'),
                        $visitor->arrived_at?->format('Y-m-d H:i'),
                        $visitor->left_at?->format('Y-m-d H:i'),
                        $visitor->registeredBy?->name,
                    ]), escape: '');
                }
            });
            fclose($out);
        }, 'visitors-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, Mailer $mailer, Webhooks $webhooks): RedirectResponse
    {
        $data = $request->validate($this->rules() + ['arrived_now' => ['boolean'], 'send_invite' => ['boolean']]);
        $arrivedNow = (bool) ($data['arrived_now'] ?? false);
        $sendInvite = ! $arrivedNow && (bool) ($data['send_invite'] ?? false) && filled($data['email'] ?? null);
        unset($data['arrived_now'], $data['send_invite']);

        $me = CurrentUser::get();
        $visitor = Visitor::create($data + [
            'registered_by_id' => $me->id,
            'arrived_at' => $arrivedNow ? now() : null,
        ]);

        if ($arrivedNow) {
            $this->tellHost($visitor, $me, $mailer);
            $webhooks->visitor('visitor.arrived', $visitor);
        }
        if ($sendInvite) {
            $this->sendInvite($visitor, $me, $mailer);
        }

        return redirect()->route('visitors.index', ['view' => $arrivedNow ? 'today' : 'expected'])
            ->with('status', match (true) {
                $arrivedNow => "{$visitor->name} is signed in.",
                $sendInvite => "{$visitor->name} is expected. We’ve emailed them their pass.",
                default => "{$visitor->name} is expected.",
            });
    }

    /**
     * Emails an expected visitor their pass (again, if they lost it).
     */
    public function invite(Visitor $visitor, Mailer $mailer): RedirectResponse
    {
        if (! $visitor->isExpected() || blank($visitor->email)) {
            return back()->with('status', "{$visitor->name} has no email address, or has already arrived.");
        }

        $this->sendInvite($visitor, CurrentUser::get(), $mailer);

        return back()->with('status', "We’ve emailed {$visitor->name} their pass.");
    }

    public function edit(Visitor $visitor): View
    {
        return view('visitors.edit', ['visitor' => $visitor, 'hosts' => User::orderBy('name')->get(['id', 'name']), 'me' => CurrentUser::get()]);
    }

    public function update(Request $request, Visitor $visitor): RedirectResponse
    {
        $visitor->update($request->validate($this->rules()));

        return redirect()->route('visitors.index', ['view' => 'all'])->with('status', "Saved {$visitor->name}’s visit.");
    }

    public function signIn(Request $request, Visitor $visitor, Mailer $mailer, Webhooks $webhooks): RedirectResponse
    {
        if (! $visitor->isExpected()) {
            return back()->with('status', "{$visitor->name} is already signed in.");
        }

        $data = $request->validate(['badge' => ['nullable', 'string', 'max:50']]);
        // Only the click that signs them in tells the host, not a double click.
        $changes = ['arrived_at' => now(), 'badge' => $data['badge'] ?? $visitor->badge];
        if (Visitor::whereKey($visitor->id)->whereNull('arrived_at')->update([...$changes, 'updated_at' => now()]) === 0) {
            return back()->with('status', "{$visitor->name} is already signed in.");
        }
        $visitor->forceFill($changes)->syncOriginal();
        $this->tellHost($visitor, CurrentUser::get(), $mailer);
        $webhooks->visitor('visitor.arrived', $visitor);

        return back()->with('status', "{$visitor->name} is signed in.".($visitor->host ? " We’ve let {$visitor->host->name} know." : ''));
    }

    public function signOut(Visitor $visitor): RedirectResponse
    {
        if (! $visitor->isOnSite()) {
            return back()->with('status', "{$visitor->name} isn’t signed in.");
        }

        Visitor::whereKey($visitor->id)->whereNull('left_at')->update(['left_at' => now(), 'updated_at' => now()]);

        return back()->with('status', "{$visitor->name} is signed out.");
    }

    public function destroy(Visitor $visitor): RedirectResponse
    {
        $visitor->delete();

        return back()->with('status', "Deleted {$visitor->name}’s visit.");
    }

    /**
     * @return Builder<Visitor>
     */
    private function visits(string $view, string $term): Builder
    {
        return Visitor::forView($view)->when($term !== '', fn (Builder $query) => $query->search($term));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'host_id' => ['nullable', 'integer', Rule::exists(User::class, 'id')],
            'purpose' => ['nullable', 'string', 'max:500'],
            'badge' => ['nullable', 'string', 'max:50'],
            'expected_at' => ['nullable', 'date', 'after_or_equal:'.Carbon::today()->subYear()->toDateString()],
        ];
    }

    /**
     * Gives the visit a pass and emails it to the visitor, after the response.
     * Their name and the host's go in as values, so nothing they typed is
     * read as a placeholder.
     */
    private function sendInvite(Visitor $visitor, User $actor, Mailer $mailer): void
    {
        $code = $visitor->issuePass();
        $visitor->forceFill(['invited_at' => now()])->save();
        $passUrl = AppUrl::route('visitor-pass.show', ['code' => $code]);
        $values = [
            'visitor' => [
                'name' => $visitor->name,
                'when' => $visitor->expected_at?->format('l j F Y \a\t H:i') ?? 'the day you arranged',
                'pass_code' => $code,
                'pass_url' => $passUrl,
            ],
            'host' => ['name' => $visitor->host?->name ?? 'Reception'],
        ];
        $address = strtolower((string) $visitor->email);

        defer(function () use ($address, $visitor, $values, $actor, $mailer, $passUrl): void {
            $template = EmailTemplate::where('key', 'visitor.invite')->first();
            if ($template !== null) {
                $mailer->send([$address => $visitor->name], $template->subject, $template->body, $values, 'visitor', $actor, $passUrl, Mailer::templateAttachments($template));
            }
        });
    }

    /**
     * Emails the host that their visitor is here, after the response.
     */
    private function tellHost(Visitor $visitor, User $actor, Mailer $mailer): void
    {
        $host = $visitor->host;
        if ($host === null || $host->is($actor) || ! $host->wantsEmail('visitor_arrived')) {
            return;
        }

        $values = ['visitor' => $visitor->emailValues(), 'actor' => ['name' => $actor->name, 'username' => $actor->username]];

        defer(function () use ($host, $values, $actor, $mailer): void {
            $template = EmailTemplate::where('key', 'visitor.arrived')->first();
            if ($template !== null) {
                $mailer->send([strtolower($host->email) => $host->name], $template->subject, $template->body, $values, 'visitor', $actor, route('visitors.index'), Mailer::templateAttachments($template));
            }
        });
    }
}
