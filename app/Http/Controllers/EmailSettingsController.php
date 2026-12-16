<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Ticket;
use App\Services\Email\Mailer;
use App\Services\Workflows\HostResolver;
use App\Support\UrgentAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Default addresses: who emails come from, who else gets the "new ticket"
 * email for each ticket category, and where urgent alerts go besides email.
 */
class EmailSettingsController extends Controller
{
    public function edit(Mailer $mailer): View
    {
        return view('emails.settings', [
            'sender' => $mailer->sender(),
            'categoryRecipients' => AppSetting::get('mail.category_recipients', []),
            'canEdit' => Gate::allows('email_settings.edit'),
            'urgent' => UrgentAlerts::settings(),
            'smsReady' => UrgentAlerts::smsIsConfigured(),
        ]);
    }

    public function update(Request $request, HostResolver $resolver): RedirectResponse
    {
        $data = $request->validate([
            'from_name' => ['required', 'string', 'max:80'],
            'from_address' => ['required', 'email:rfc', 'max:255'],
            'categories' => ['array'],
            'categories.*' => ['nullable', 'string', 'max:1000'],
            'urgent_url' => ['nullable', 'string', 'max:2000', 'url:https'],
            'urgent_url_clear' => ['boolean'],
            'urgent_format' => ['nullable', Rule::in(array_keys(UrgentAlerts::FORMATS))],
            'urgent_numbers' => ['nullable', 'string', 'max:1000'],
            'urgent_events' => ['array'],
            'urgent_events.*' => [Rule::in(array_keys(UrgentAlerts::EVENTS))],
        ]);

        // The webhook address is a secret: a blank box keeps the saved one.
        $current = UrgentAlerts::settings();
        $url = $request->boolean('urgent_url_clear') ? null : (($data['urgent_url'] ?? null) ?: $current['url']);
        if (filled($data['urgent_url'] ?? null) && ! $resolver->isPublic((string) parse_url($url, PHP_URL_HOST))) {
            throw ValidationException::withMessages(['urgent_url' => 'The webhook must be on the public internet.']);
        }
        $numbers = preg_split('/[\s,;]+/', (string) ($data['urgent_numbers'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($numbers as $number) {
            if (! preg_match('/^\+[1-9]\d{6,14}$/', $number)) {
                throw ValidationException::withMessages(['urgent_numbers' => "“{$number}” isn’t a mobile number in international form, such as +447700900123."]);
            }
        }

        $categoryRecipients = [];
        foreach (array_keys(Ticket::CATEGORIES) as $category) {
            $addresses = preg_split('/[\s,;]+/', (string) ($data['categories'][$category] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            foreach ($addresses as $address) {
                if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
                    throw ValidationException::withMessages(["categories.{$category}" => "“{$address}” isn’t a valid email address."]);
                }
            }
            if ($addresses !== []) {
                $categoryRecipients[$category] = array_values(array_unique(array_map('strtolower', $addresses)));
            }
        }

        AppSetting::put('mail.from_name', $data['from_name']);
        AppSetting::put('mail.from_address', $data['from_address']);
        AppSetting::put('mail.category_recipients', $categoryRecipients);
        UrgentAlerts::save([
            'url' => $url,
            'format' => $data['urgent_format'] ?? 'teams',
            'numbers' => array_values(array_unique($numbers)),
            'events' => array_values($data['urgent_events'] ?? []),
        ]);

        return redirect()->route('email-settings.edit')->with('status', 'Email settings saved.');
    }
}
