<?php

namespace Tests\Feature;

use App\Models\ActionRun;
use App\Models\AiToken;
use App\Models\AiTokenCall;
use App\Models\BellNotification;
use App\Models\SentReminder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneOldRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_notifications_reminder_notes_ai_calls_and_action_runs_are_pruned(): void
    {
        $this->travelTo('2026-12-11 03:00:00');
        $person = User::factory()->create();
        $notification = fn (string $createdAt, ?string $readAt) => BellNotification::create([
            'id' => (string) Str::uuid(), 'type' => 'reminder', 'notifiable_type' => $person->getMorphClass(), 'notifiable_id' => $person->id,
            'data' => [], 'read_at' => $readAt, 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $readLongAgo = $notification('2026-08-01 09:00', '2026-08-01 10:00');
        $readRecently = $notification('2026-10-01 09:00', '2026-10-01 10:00');
        $unreadForMonths = $notification('2026-03-01 09:00', null);
        $unreadForOverAYear = $notification('2025-12-01 09:00', null);

        $reminder = fn (string $key, string $sentAt) => SentReminder::forceCreate(['reminder_key' => $key, 'sent_at' => $sentAt]);
        $reminder('training:1:2025-10-01:0', '2025-10-01 07:00');
        $reminder('training:2:2026-01-01:30', '2025-12-02 07:00');

        $token = AiToken::issue($person, 'Laptop')['token'];
        AiTokenCall::forceCreate(['token_id' => $token->id, 'tool' => 'people.find', 'ok' => true, 'created_at' => '2025-12-01 09:00']);
        AiTokenCall::forceCreate(['token_id' => $token->id, 'tool' => 'tickets.list', 'ok' => true, 'created_at' => '2026-12-01 09:00']);

        ActionRun::factory()->create(['action_name' => 'Old run', 'started_at' => '2026-06-01 09:00']);
        ActionRun::factory()->create(['action_name' => 'Recent run', 'started_at' => '2026-07-01 09:00']);

        $this->artisan('model:prune', ['--model' => [BellNotification::class, SentReminder::class, AiTokenCall::class, ActionRun::class]])->assertSuccessful();

        $this->assertEqualsCanonicalizing([$readRecently->id, $unreadForMonths->id], BellNotification::pluck('id')->all());
        $this->assertModelMissing($readLongAgo);
        $this->assertModelMissing($unreadForOverAYear);
        $this->assertSame(['training:2:2026-01-01:30'], SentReminder::pluck('reminder_key')->all());
        $this->assertSame(['tickets.list'], AiTokenCall::pluck('tool')->all());
        $this->assertSame(['Recent run'], ActionRun::pluck('action_name')->all());
        $this->assertSame(1, $person->notifications()->whereKey($readRecently->id)->count());
    }

    public function test_pruning_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('artisan model:prune')->assertSuccessful();
    }
}
