<?php

namespace App\Support;

use App\Models\AppSetting;
use App\Services\Workflows\HostResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SOS presses, break-in alarms and serious incidents also go to a Teams or
 * Slack channel and by text message, when an admin has set them up on the
 * Email settings page. A failure is logged and never stops the page.
 */
class UrgentAlerts
{
    public const EVENTS = [
        'sos' => 'Someone presses SOS',
        'alarm' => 'A break-in alarm is recorded',
        'incident' => 'A high or critical incident is reported',
    ];

    public const FORMATS = ['teams' => 'Microsoft Teams (Workflows webhook)', 'slack' => 'Slack or Google Chat'];

    public function __construct(private HostResolver $resolver) {}

    /**
     * @return array{url: string|null, format: string, numbers: list<string>, events: list<string>}
     */
    public static function settings(): array
    {
        $saved = (array) AppSetting::get('alerts.urgent', []);
        $url = null;
        if (! empty($saved['url'])) {
            try {
                $url = Crypt::decryptString((string) $saved['url']);
            } catch (Throwable) {
                $url = null;
            }
        }

        return [
            'url' => $url,
            'format' => array_key_exists($saved['format'] ?? '', self::FORMATS) ? $saved['format'] : 'teams',
            'numbers' => array_values((array) ($saved['numbers'] ?? [])),
            'events' => array_values(array_intersect((array) ($saved['events'] ?? []), array_keys(self::EVENTS))),
        ];
    }

    /**
     * @param  array{url: string|null, format: string, numbers: list<string>, events: list<string>}  $settings
     */
    public static function save(array $settings): void
    {
        AppSetting::put('alerts.urgent', [
            'url' => $settings['url'] ? Crypt::encryptString($settings['url']) : null,
            'format' => $settings['format'],
            'numbers' => $settings['numbers'],
            'events' => $settings['events'],
        ]);
    }

    public static function smsIsConfigured(): bool
    {
        return filled(config('services.twilio.sid')) && filled(config('services.twilio.token')) && filled(config('services.twilio.from'));
    }

    /**
     * Sends after the response, so the person pressing SOS isn't kept waiting.
     *
     * @param  string  $path  A path inside Fort Vale, e.g. "/lone-working#sos-3".
     */
    public function send(string $event, string $text, string $path): void
    {
        $settings = self::settings();
        if (! in_array($event, $settings['events'], true)) {
            return;
        }

        $link = AppUrl::path($path);
        defer(function () use ($settings, $text, $link): void {
            if ($settings['url']) {
                $this->toChat($settings['url'], $settings['format'], $text, $link);
            }
            foreach ($settings['numbers'] as $number) {
                $this->toPhone($number, "{$text} {$link}");
            }
        });
    }

    private function toChat(string $url, string $format, string $text, string $link): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $address = $this->resolver->publicAddress($host);
        if ($address === null) {
            Log::warning("Urgent alert not sent: {$host} is not a public internet address.");

            return;
        }

        $payload = $format === 'slack'
            ? ['text' => "{$text}\n{$link}"]
            : ['type' => 'message', 'attachments' => [[
                'contentType' => 'application/vnd.microsoft.card.adaptive',
                'content' => [
                    '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
                    'type' => 'AdaptiveCard',
                    'version' => '1.4',
                    'body' => [['type' => 'TextBlock', 'text' => $text, 'wrap' => true, 'weight' => 'Bolder']],
                    'actions' => [['type' => 'Action.OpenUrl', 'title' => 'Open in Fort Vale', 'url' => $link]],
                ],
            ]]];

        try {
            $response = Http::timeout(10)->withoutRedirecting()
                ->withOptions(HostResolver::pinnedTo($url, $address))
                ->post($url, $payload);
            if ($response->failed()) {
                Log::warning("Urgent alert to {$host} failed: {$response->status()}.");
            }
        } catch (ConnectionException $exception) {
            Log::warning("Urgent alert to {$host} failed: {$exception->getMessage()}");
        }
    }

    private function toPhone(string $number, string $text): void
    {
        if (! self::smsIsConfigured()) {
            return;
        }

        try {
            $sid = (string) config('services.twilio.sid');
            $response = Http::timeout(10)->asForm()
                ->withBasicAuth($sid, (string) config('services.twilio.token'))
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                    'From' => config('services.twilio.from'),
                    'To' => $number,
                    'Body' => mb_substr($text, 0, 600),
                ]);
            if ($response->failed()) {
                Log::warning("Text alert to {$number} failed: {$response->status()}.");
            }
        } catch (ConnectionException $exception) {
            Log::warning("Text alert to {$number} failed: {$exception->getMessage()}");
        }
    }
}
