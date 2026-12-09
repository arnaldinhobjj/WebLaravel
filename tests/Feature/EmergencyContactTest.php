<?php

namespace Tests\Feature;

use App\Models\EmergencyContact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmergencyContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_keep_their_own_contacts_and_only_managers_see_others(): void
    {
        $sam = User::factory()->create(['name' => 'Sam Okafor']);

        $this->actingAs($sam)->put(route('emergency-contacts.update'), ['contacts' => [1 => ['name' => '', 'phone' => '']]])
            ->assertSessionHasErrors(['contacts.1.name' => 'Give at least one contact.']);
        $this->put(route('emergency-contacts.update'), ['contacts' => [
            1 => ['name' => 'Ada Okafor', 'relationship' => 'Wife', 'phone' => '07700 900111'],
            2 => ['name' => 'Ben Okafor', 'relationship' => '', 'phone' => 'call me'],
        ]])->assertSessionHasErrors(['contacts.2.relationship' => 'Say who they are to you.', 'contacts.2.phone' => 'Use digits, spaces, + and brackets only.']);
        $this->put(route('emergency-contacts.update'), ['contacts' => [
            1 => ['name' => 'Ada Okafor', 'relationship' => 'Wife', 'phone' => '07700 900111'],
            2 => ['name' => 'Ben Okafor', 'relationship' => 'Brother', 'phone' => '+44 7700 900222'],
        ]])->assertSessionHas('status', 'Emergency contacts saved.');
        $this->assertSame(2, EmergencyContact::where('user_id', $sam->id)->count());

        // Clearing the second row removes it.
        $this->put(route('emergency-contacts.update'), ['contacts' => [1 => ['name' => 'Ada Okafor', 'relationship' => 'Wife', 'phone' => '07700 900111'], 2 => ['name' => '', 'relationship' => '', 'phone' => '']]]);
        $this->assertSame(['Ada Okafor'], EmergencyContact::where('user_id', $sam->id)->pluck('name')->all());
        $this->get(route('directory.show', $sam))->assertSee('Ada Okafor')->assertSee('Change your emergency contacts');

        $colleague = User::factory()->withPermissions('directory.view')->create();
        $this->actingAs($colleague)->get(route('directory.show', $sam))->assertOk()->assertDontSee('Ada Okafor');
        $manager = User::factory()->withPermissions('directory.view', 'emergency_contacts.view')->create();
        $this->actingAs($manager)->get(route('directory.show', $sam))->assertSee('Ada Okafor')->assertSee('tel:07700900111', false);
    }
}
