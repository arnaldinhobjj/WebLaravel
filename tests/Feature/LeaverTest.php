<?php

namespace Tests\Feature;

use App\Models\AccessCredential;
use App\Models\Equipment;
use App\Models\LeaverChecklist;
use App\Models\LeaverTask;
use App\Models\Locker;
use App\Models\LockerBank;
use App\Models\ParkingPermit;
use App\Models\SiteKey;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaverTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_leaver_gets_the_standard_list_and_sees_what_to_hand_back(): void
    {
        $manager = User::factory()->withPermissions('onboarding.view', 'onboarding.edit', 'keys.view')->create(['name' => 'Helena Brandt']);
        $leaver = User::factory()->create(['name' => 'Tom Achebe']);
        LeaverTask::create(['title' => 'Exit interview', 'position' => 0]);
        LeaverTask::create(['title' => 'Close accounts', 'position' => 1]);

        $this->actingAs($manager)->post(route('leavers.store'), ['user_id' => $leaver->id, 'leaves_on' => '2026-12-31'])
            ->assertSessionHas('status', 'Started a leaver checklist for Tom Achebe.');
        $this->post(route('leavers.store'), ['user_id' => $leaver->id, 'leaves_on' => '2026-12-31'])->assertSessionHasErrors(['user_id' => 'They already have a checklist.']);
        $checklist = LeaverChecklist::sole();
        $this->assertSame(['Exit interview', 'Close accounts'], $checklist->items->pluck('title')->all());
        $this->get(route('leavers.show', $checklist))->assertSee('Nothing on the registers');

        $key = SiteKey::factory()->create(['code' => 'K-101', 'opens' => 'Plant room']);
        $key->issueTo($leaver, $manager, null, null);
        $returned = SiteKey::factory()->create(['code' => 'K-102']);
        $returned->issueTo($leaver, $manager, null, null)->update(['returned_at' => now()]);
        Equipment::factory()->create(['asset_tag' => 'FV-0042', 'name' => 'Cordless drill', 'status' => 'in_store'])->lendTo($leaver, $manager, null, null);
        $bank = LockerBank::create(['name' => 'Changing room B', 'location' => 'Building C', 'prefix' => 'B']);
        Locker::create(['locker_bank_id' => $bank->id, 'number' => 12, 'user_id' => $leaver->id]);
        ParkingPermit::factory()->create(['registration' => 'AB12CDE', 'user_id' => $leaver->id]);
        ParkingPermit::factory()->create(['registration' => 'OLD1', 'user_id' => $leaver->id, 'revoked_at' => now()]);
        AccessCredential::factory()->create(['kind' => 'badge', 'number' => 'B-77', 'user_id' => $leaver->id]);
        AccessCredential::factory()->create(['number' => 'B-78', 'user_id' => $leaver->id, 'returned_on' => today()]);

        $this->assertSame(
            ['Key: K-101 Plant room', 'On loan: FV-0042 Cordless drill', 'Locker: B-12 · Changing room B', 'Badge: B-77'],
            collect($checklist->holdings())->reject(fn (array $holding): bool => $holding['what'] === 'Parking permit')->map(fn (array $holding): string => "{$holding['what']}: {$holding['detail']}")->values()->all(),
        );
        $this->get(route('leavers.show', $checklist))->assertOk()
            ->assertSee('<a href="'.route('keys.show', $key).'">K-101 Plant room</a>', false)
            ->assertSee('B-12 · Changing room B')->assertDontSee(route('lockers.show', $bank))
            ->assertSee('AB12CDE')->assertDontSee('OLD1')->assertDontSee('K-102')->assertDontSee('B-78');

        [$interview] = $checklist->items->all();
        $this->post(route('leavers.toggle', [$checklist, $interview]))->assertSessionHas('status', 'Done: Exit interview.');
        $this->get(route('leavers.index'))->assertSee('1 of 2');
    }

    public function test_leavers_are_for_people_managers(): void
    {
        $this->actingAs(User::factory()->create())->get(route('leavers.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('onboarding.view')->create())->get(route('leavers.index'))->assertOk()->assertDontSee('Start checklist');
    }
}
