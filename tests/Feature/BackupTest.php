<?php

namespace Tests\Feature;

use App\Models\BackupJob;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    public function test_backups_are_checked_test_restored_and_failures_tell_whoever_looks_after_them(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Tag::everyone()->update(['permissions' => []]);
        $it = User::factory()->withPermissions('backups.view', 'backups.create', 'backups.edit')->create(['name' => 'Sam Okafor']);
        $other = User::factory()->withPermissions('backups.view', 'backups.edit')->create();
        $owner = User::factory()->withPermissions('backups.view')->create(['name' => 'Priya Natarajan']);

        $this->actingAs($it)->post(route('backups.store'), ['name' => '', 'covers' => '', 'destination' => '', 'frequency' => 'daily', 'restore_test_every_months' => 3])
            ->assertSessionHasErrors(['name' => 'Name it, e.g. “WMS database”.', 'covers' => 'Say what it backs up.', 'destination' => 'Say where the backups go.']);
        $this->post(route('backups.store'), ['name' => 'WMS database', 'covers' => 'Stock, orders and locations', 'destination' => 'Cloud storage', 'frequency' => 'daily', 'offsite' => '1', 'restore_test_every_months' => 3, 'owner_id' => $owner->id])
            ->assertSessionHas('status', 'WMS database added. Check it ran, and test a restore.');
        $job = BackupJob::sole();
        $this->get(route('backups.index'))->assertSeeInOrder(['Failing', '0', 'Checks due', '1', 'Test restores due', '1', 'Kept off site', '1 of 1', 'WMS database', 'Cloud storage', 'off site', 'Daily', 'Never', 'due', 'Never', 'due', 'Priya Natarajan']);

        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-10', 'kind' => 'backup', 'result' => 'ok', 'restore_minutes' => 20])
            ->assertSessionHasErrors(['restore_minutes' => 'Only a test restore has a restore time.'], errorBag: 'check');
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-10', 'kind' => 'backup', 'result' => 'ok'])->assertSessionHas('status', 'Recorded. Next check due by 17 Dec 2026.');
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-10', 'kind' => 'restore', 'result' => 'failed'])
            ->assertSessionHasErrors(['notes' => 'Say what failed and what’s being done about it.'], errorBag: 'check');
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-10', 'kind' => 'restore', 'result' => 'failed', 'restore_minutes' => 45, 'notes' => 'Restore stopped at 80%: the encryption key was the old one.'])
            ->assertSessionHas('status', 'Failure recorded; the people who look after backups have been told. Next test restore due by 10 Mar 2027.');
        foreach ([$other, $owner] as $person) {
            $this->assertSame('Test restore failed: WMS database — Restore stopped at 80%: the encryption key was the old one. Recorded by Sam Okafor.', $person->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->sole());
        }
        $this->assertCount(0, $it->notifications);
        $this->get(route('backups.index'))->assertSeeInOrder(['Failing', '1', 'Checks due', '0', 'Test restores due', '0', 'WMS database', 'Failing']);
        // A routine check that it ran doesn't clear the failed restore; only a restore that works does.
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-10', 'kind' => 'backup', 'result' => 'ok']);
        $this->get(route('backups.index'))->assertSeeInOrder(['Failing', '1', 'Checks due', '0', 'Test restores due', '0', 'WMS database', 'Failing']);
        $this->get(route('backups.show', $job))->assertSeeInOrder(['WMS database', 'Failing', 'Daily to Cloud storage']);

        $this->travelTo('2026-12-11 10:00:00');
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-11', 'kind' => 'restore', 'result' => 'ok', 'restore_minutes' => 38])->assertSessionHas('status', 'Recorded. Next test restore due by 11 Mar 2027.');
        $this->get(route('backups.show', $job))->assertSeeInOrder(['OK', 'Last test restore', '11 Dec 2026', 'took 38 min', 'History', '11 Dec 2026', 'Test restore', '38 min', 'OK', '10 Dec 2026', 'Test restore', 'Failed', 'encryption key', '10 Dec 2026', 'Backups ran', 'OK']);

        // The owner records checks without edit permission; others who can only look can't.
        $this->actingAs($owner)->post(route('backups.check', $job), ['checked_on' => '2026-12-11', 'kind' => 'backup', 'result' => 'ok'])->assertSessionHas('status', 'Recorded. Next check due by 18 Dec 2026.');
        $this->actingAs(User::factory()->withPermissions('backups.view')->create())->post(route('backups.check', $job), ['checked_on' => '2026-12-11', 'kind' => 'backup', 'result' => 'ok'])->assertForbidden();

        $this->actingAs($it)->post(route('backups.retire', $job))->assertSessionHas('status', 'Retired. It won’t be flagged any more.');
        $this->post(route('backups.check', $job), ['checked_on' => '2026-12-11', 'kind' => 'backup', 'result' => 'ok'])->assertForbidden();
        $this->get(route('backups.index', ['tab' => 'retired']))->assertSee('WMS database');
    }

    public function test_backups_need_their_permissions(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $job = BackupJob::create(['name' => 'File server', 'covers' => 'Shared drives', 'destination' => 'NAS', 'frequency' => 'daily', 'status' => 'active']);

        $this->actingAs(User::factory()->create())->get(route('backups.index'))->assertForbidden();
        $this->actingAs(User::factory()->withPermissions('backups.view')->create())->get(route('backups.show', $job))->assertOk()->assertDontSee('Record a check');
        $this->post(route('backups.retire', $job))->assertForbidden();
        $this->post(route('backups.store'), ['name' => 'X'])->assertForbidden();
    }
}
