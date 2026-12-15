<?php

namespace Tests\Feature;

use App\Models\Parcel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailroomTest extends TestCase
{
    use RefreshDatabase;

    public function test_reception_logs_a_delivery_notifies_the_person_and_records_who_collected_it(): void
    {
        $this->travelTo('2026-12-07 09:00:00');
        $reception = User::factory()->withPermissions('mailroom.view', 'mailroom.create', 'mailroom.edit')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe']);

        $this->actingAs($reception)->post(route('mailroom.store'), ['user_id' => $tom->id, 'size' => 'small', 'carrier' => 'DPD', 'sender' => 'Screwfix', 'shelf' => 'A1', 'tracking' => '1550 2234'])
            ->assertRedirect(route('mailroom.index'))->assertSessionHas('status', 'Logged a Small parcel for Tom Achebe and let them know.');
        $this->post(route('mailroom.store'), ['size' => 'small'])->assertSessionHasErrors(['user_id' => 'Choose who it is for.']);
        $parcel = Parcel::sole();

        $notification = $tom->notifications()->sole();
        $this->assertSame('A parcel has arrived for you', $notification->data['title']);
        $this->assertSame('Small parcel from Screwfix (DPD) · Shelf A1 · Collect it from reception', $notification->data['detail']);

        $this->get(route('mailroom.index', ['q' => '2234']))->assertOk()->assertSee('Tom Achebe')->assertSee('Small parcel from Screwfix');
        $this->get(route('mailroom.index', ['q' => 'nobody']))->assertOk()->assertSee('Nothing waiting to be collected.');

        $this->travelTo('2026-12-11 09:00:00');
        $this->get(route('mailroom.index'))->assertOk()->assertSee('4 days');

        $this->post(route('mailroom.collect', $parcel), ['collected_by' => 'Sam for Tom'])->assertSessionHas('status', 'Handed Tom Achebe’s Small parcel to Sam for Tom.');
        $this->assertSame($reception->id, $parcel->fresh()->handed_over_by_id);
        $this->post(route('mailroom.collect', $parcel))->assertStatus(422);
        $this->get(route('mailroom.index', ['tab' => 'collected']))->assertOk()->assertSee('by Sam for Tom');
        $this->get(route('mailroom.index'))->assertOk()->assertDontSee('Hand over');
    }

    public function test_people_see_their_own_post_but_not_the_mailroom(): void
    {
        $tom = User::factory()->create();
        $sam = User::factory()->create();
        Parcel::create(['user_id' => $tom->id, 'size' => 'letter', 'sender' => 'HMRC', 'received_at' => now()]);
        Parcel::create(['user_id' => $sam->id, 'size' => 'large', 'sender' => 'Amazon', 'received_at' => now()]);

        $this->actingAs($tom)->get(route('mailroom.mine'))->assertOk()->assertSee('Letter from HMRC')->assertDontSee('Amazon');
        $this->get(route('mailroom.index'))->assertForbidden();
        $this->post(route('mailroom.collect', Parcel::where('user_id', $tom->id)->sole()))->assertForbidden();
    }

    public function test_old_waiting_post_still_shows_after_many_newer_deliveries(): void
    {
        $tom = User::factory()->create();
        Parcel::create(['user_id' => $tom->id, 'size' => 'small', 'sender' => 'Screwfix', 'received_at' => now()->subDays(20)]);
        foreach (range(1, 55) as $daysAgo) {
            Parcel::create(['user_id' => $tom->id, 'size' => 'letter', 'sender' => "Sender {$daysAgo}", 'received_at' => now()->subDays(20)->addHours($daysAgo), 'collected_at' => now()]);
        }

        $this->actingAs($tom)->get(route('mailroom.mine'))->assertOk()
            ->assertSee('Small parcel from Screwfix')->assertDontSee('Nothing waiting for you');
    }

    public function test_a_second_click_on_collected_keeps_who_collected_it(): void
    {
        $reception = User::factory()->withPermissions('mailroom.view', 'mailroom.edit')->create();
        $parcel = Parcel::create(['user_id' => User::factory()->create()->id, 'size' => 'small', 'received_at' => now()]);

        $this->meanwhileOnceLoaded(Parcel::class, fn (Parcel $loaded) => Parcel::whereKey($loaded->id)->update(['collected_at' => now(), 'collected_by' => 'Sam for Tom']));
        $this->actingAs($reception)->post(route('mailroom.collect', $parcel), ['collected_by' => 'Someone else'])->assertStatus(422);

        $this->assertSame('Sam for Tom', $parcel->fresh()->collected_by);
    }
}
