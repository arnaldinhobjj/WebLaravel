<?php

namespace App\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use App\Models\Visitor;
use App\Notifications\DueDateReminder;
use App\Services\Email\Mailer;
use App\Support\AppUrl;
use App\Support\VisitorKiosk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
    }

    public function signIn(Request $request, string $token, Mailer $mailer): RedirectResponse
    {
        abort_unless(VisitorKiosk::accepts($token), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'host' => ['required', 'string', 'max:120'],
        ], [], ['host' => 'who you are visiting']);

        $hosts = User::active()->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['host']))])->get();
        if ($hosts->count() !== 1) {
            throw ValidationException::withMessages(['host' => 'Choose the person you’re visiting from the list.']);
        }
        $host = $hosts->sole();

        // Someone expected today under that name signs in to their booking.
        $visitor = Visitor::whereNull('arrived_at')->where('host_id', $host->id)->whereDate('expected_at', today())
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($data['name']))])->first();
        if ($visitor !== null) {
            Visitor::whereKey($visitor->id)->whereNull('arrived_at')->update(['arrived_at' => now(), 'updated_at' => now()]);
        } else {
            $visitor = Visitor::create(['name' => trim($data['name']), 'company' => $data['company'] ?? null, 'host_id' => $host->id, 'purpose' => 'Signed in at reception', 'arrived_at' => now()]);
        }

        $host->notify(new DueDateReminder("{$visitor->name} is at reception", $data['company'] ? "From {$data['company']}." : 'Signed in on the reception tablet.', route('visitors.index', ['view' => 'on_site'], false)));
        if ($host->wantsEmail('visitor_arrived')) {
            $values = ['visitor' => ['url' => AppUrl::route('visitors.index')] + $visitor->fresh()->emailValues(), 'actor' => ['name' => 'Reception', 'username' => '']];
            defer(function () use ($host, $values, $mailer): void {
                $template = EmailTemplate::where('key', 'visitor.arrived')->first();
                if ($template !== null) {
                    $mailer->send([strtolower($host->email) => $host->name], $template->subject, $template->body, $values, 'visitor', null, AppUrl::route('visitors.index'), Mailer::templateAttachments($template));
                }
            });
        }

        return redirect()->route('kiosk.show', $token)->with('status', "Welcome, {$visitor->name}. We’ve told {$host->name} you’re here.");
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
}
