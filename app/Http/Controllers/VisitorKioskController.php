<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\DueDateReminder;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use App\Support\VisitorAgreement;
use App\Support\VisitorKiosk;
use App\Support\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The reception tablet: visitors sign themselves in and out, and their host
 * hears they've arrived. No sign-in; the secret link is the key. Visitors
 * see only the names of people they can visit, never the visitor log.
 */
class VisitorKioskController extends Controller
{
    public function show(string $token): View
    {
        abort_unless(VisitorKiosk::accepts($token), 404);

        return view('visitors.kiosk', [
            'token' => $token,
            'hosts' => User::active()->orderBy('name')->pluck('name')->unique()->values(),
            'agreement' => VisitorAgreement::current(),
        ]);
    }

    public function signIn(Request $request, string $token, Mailer $mailer, Webhooks $webhooks): RedirectResponse
    {
        abort_unless(VisitorKiosk::accepts($token), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'host' => ['required', 'string', 'max:120'],
            ...$this->agreementRule(),
        ], ['agree.accepted' => 'Please read and agree to the site rules.'], ['host' => 'who you are visiting']);

        $hosts = User::active()->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['host']))])->get();
        if ($hosts->count() !== 1) {
            throw ValidationException::withMessages(['host' => 'Choose the person you’re visiting from the list.']);
        }
        $host = $hosts->sole();

        // Someone expected today under that name signs in to their booking.
        $visitor = Visitor::whereNull('arrived_at')->where('host_id', $host->id)->whereDate('expected_at', today())
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($visitor !== null) {
            $arrived = Visitor::whereKey($visitor->id)->whereNull('arrived_at')->update(['arrived_at' => now(), 'updated_at' => now(), ...$this->agreed()]) > 0;
        } else {
            $visitor = Visitor::create(['name' => trim($data['name']), 'company' => $data['company'] ?? null, 'host_id' => $host->id, 'purpose' => 'Signed in at reception', 'arrived_at' => now()]);
            $visitor->forceFill($this->agreed())->save();
            $arrived = true;
        }
        if ($arrived) {
            $webhooks->visitor('visitor.arrived', $visitor->refresh());
        }

        $this->tellHost($visitor, $host, $mailer);

        return redirect()->route('kiosk.show', $token)->with('status', "Welcome, {$visitor->name}. We’ve told {$host->name} you’re here.");
    }

    /**
     * Signs in an expected visitor by the code on their pass, scanned or typed.
     */
    public function signInWithPass(Request $request, string $token, Mailer $mailer, Webhooks $webhooks): RedirectResponse
    {
        abort_unless(VisitorKiosk::accepts($token), 404);
        $data = Validator::make($request->all(), ['code' => ['required', 'string', 'max:40'], ...$this->agreementRule()], ['agree.accepted' => 'Please read and agree to the site rules.'])->validateWithBag('pass');

        $visitor = Visitor::with('host')->where('pass_code', Visitor::normalisePassCode($data['code']))->first();
        if ($visitor === null || $visitor->hasLeft()) {
            throw ValidationException::withMessages(['code' => 'We don’t recognise that pass. Please sign in with your name instead.'])->errorBag('pass');
        }
        if ($visitor->isOnSite()) {
            return redirect()->route('kiosk.show', $token)->with('status', "Welcome back, {$visitor->name}. You’re already signed in.");
        }
        if (Visitor::whereKey($visitor->id)->whereNull('arrived_at')->update(['arrived_at' => now(), 'updated_at' => now(), ...$this->agreed()]) > 0) {
            $webhooks->visitor('visitor.arrived', $visitor->refresh());
            if ($visitor->host !== null && $visitor->host->isActive()) {
                $this->tellHost($visitor, $visitor->host, $mailer);
            }
        }

        return redirect()->route('kiosk.show', $token)->with('status', "Welcome, {$visitor->name}.".($visitor->host ? " We’ve told {$visitor->host->name} you’re here." : ' Please let reception know you’ve arrived.'));
    }

    public function signOut(Request $request, string $token): RedirectResponse
    {
        abort_unless(VisitorKiosk::accepts($token), 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);

        $onSite = Visitor::onSite()->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->get();
        if ($onSite->isEmpty()) {
            throw ValidationException::withMessages(['leaving_name' => 'We couldn’t find anyone signed in with that name. Please ask at reception.'])->errorBag('leaving');
        }
        Visitor::whereKey($onSite->modelKeys())->whereNull('left_at')->update(['left_at' => now(), 'updated_at' => now()]);

        return redirect()->route('kiosk.show', $token)->with('status', 'Thanks for visiting. You’re signed out.');
    }

    /**
     * Makes a new secret link for the tablet (the old one stops working) and shows it once.
     */
    public function setUp(): RedirectResponse
    {
        $link = AppUrl::route('kiosk.show', ['token' => VisitorKiosk::makeToken()]);

        return redirect()->route('visitors.index')->with('kiosk_link', $link)->with('status', 'Reception tablet link made. Open it on the tablet now: it won’t be shown again.');
    }

    public function turnOff(): RedirectResponse
    {
        VisitorKiosk::forget();

        return redirect()->route('visitors.index')->with('status', 'The reception tablet link no longer works.');
    }

    /**
     * Saves the site rules (or NDA) visitors agree to on the tablet. Empty: they aren't asked.
     */
    public function saveAgreement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'agreement_title' => ['nullable', 'string', 'max:80'],
            'agreement_text' => ['nullable', 'string', 'max:'.VisitorAgreement::MAX_TEXT],
        ]);
        VisitorAgreement::save(trim($data['agreement_title'] ?? '') ?: 'Site rules', (string) ($data['agreement_text'] ?? ''));

        return redirect()->route('visitors.index')->with('status', VisitorAgreement::current() ? 'Saved. Visitors agree to these rules when they sign in on the tablet.' : 'Visitors are no longer asked to agree to rules.');
    }

    /**
     * @return array<string, list<string>>
     */
    private function agreementRule(): array
    {
        return VisitorAgreement::current() ? ['agree' => ['accepted']] : [];
    }

    /**
     * @return array{agreed_at?: Carbon, agreement_version?: int}
     */
    private function agreed(): array
    {
        $agreement = VisitorAgreement::current();

        return $agreement ? ['agreed_at' => now(), 'agreement_version' => $agreement['version']] : [];
    }

    /**
     * Rings the host's bell and, if they want it, emails them.
     */
    private function tellHost(Visitor $visitor, User $host, Mailer $mailer): void
    {
        $host->notify(new DueDateReminder("{$visitor->name} is at reception", $visitor->company ? "From {$visitor->company}." : 'Signed in on the reception tablet.', route('visitors.index', ['view' => 'on_site'], false)));
        if ($host->wantsEmail('visitor_arrived')) {
            $values = ['visitor' => ['url' => AppUrl::route('visitors.index')] + $visitor->fresh()->emailValues(), 'actor' => ['name' => 'Reception', 'username' => '']];
            defer(function () use ($host, $values, $mailer): void {
                $template = EmailTemplate::where('key', 'visitor.arrived')->first();
                if ($template !== null) {
                    $mailer->send([strtolower($host->email) => $host->name], $template->subject, $template->body, $values, 'visitor', null, AppUrl::route('visitors.index'), Mailer::templateAttachments($template));
                }
            });
        }
    }
}
