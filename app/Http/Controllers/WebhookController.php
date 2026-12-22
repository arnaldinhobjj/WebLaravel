<?php

namespace App\Http\Controllers;

use App\Models\Webhook;
use App\Models\WebhookRetry;
use App\Support\CurrentUser;
use App\Support\Webhooks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Settings → Webhooks: telling other systems when an incident is reported,
 * a ticket is closed and so on.
 */
class WebhookController extends Controller
{
    public function index(): View
    {
        return view('settings.webhooks', [
            'webhooks' => Webhook::withCount('retries')->orderBy('name')->get(),
            // Retries run every minute, so one this late means the scheduler isn't running.
            'retriesStuck' => WebhookRetry::whereRelation('webhook', 'active', true)->where('retry_at', '<', now()->subHour())->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $webhook = Webhook::create([...$data, 'active' => true, 'created_by_id' => CurrentUser::get()->id]);

        return redirect()->route('webhooks.index')->with('webhook_secret', ['name' => $webhook->name, 'secret' => $webhook->secret]);
    }

    public function update(Request $request, Webhook $webhook): RedirectResponse
    {
        $data = $request->validate([
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhook::EVENTS))],
            'active' => ['boolean'],
        ], ['events.required' => 'Tick at least one event.']);
        $active = $request->boolean('active');
        $webhook->update(['events' => array_values($data['events']), 'active' => $active]);
        if ($active) {
            $webhook->forceFill(['failures' => 0])->save();
        }

        return back()->with('status', "Saved {$webhook->name}.");
    }

    public function test(Webhook $webhook, Webhooks $webhooks): RedirectResponse
    {
        return back()->with('status', $webhooks->ping($webhook)
            ? "The test reached {$webhook->host()}."
            : "The test didn’t get through: {$webhook->fresh()->last_error}");
    }

    public function destroy(Webhook $webhook): RedirectResponse
    {
        $webhook->delete();

        return back()->with('status', "Removed {$webhook->name}. Nothing more is sent to it.");
    }

    /**
     * @return array{name: string, url: string, events: list<string>}
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:500', 'url:https'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => [Rule::in(array_keys(Webhook::EVENTS))],
        ], ['url.url' => 'Give a full address starting with https://.', 'events.required' => 'Tick at least one event.']);

        return ['name' => trim($data['name']), 'url' => trim($data['url']), 'events' => array_values($data['events'])];
    }
}
