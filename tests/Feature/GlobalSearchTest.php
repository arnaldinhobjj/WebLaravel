<?php

namespace Tests\Feature;

use App\Models\ParkingPermit;
use App\Models\PolicyDocument;
use App\Models\SiteKey;
use App\Models\Tag;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkPermit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_finds_records_across_registers(): void
    {
        $me = User::factory()->withPermissions('keys.view', 'parking.view', 'work_permits.view', 'fleet.view', 'policies.view', 'policies.edit')->create();
        $key = SiteKey::factory()->create(['code' => 'K-101', 'opens' => 'Compressor house']);
        ParkingPermit::factory()->create(['registration' => 'LK70PRN', 'vehicle' => 'Blue Golf']);
        $permit = WorkPermit::factory()->create(['title' => 'Repair the compressor guard']);
        $van = Vehicle::factory()->create(['registration' => 'YD68TRG', 'make_model' => 'VW Caddy']);
        $policy = new PolicyDocument(['title' => 'Noise at work']);
        $policy->publish('Wear ear defenders near the compressor.', null, $me);

        $response = $this->actingAs($me)->getJson(route('find', ['q' => 'compressor']))->assertOk();
        $this->assertSame(['Keys', 'Permits to work', 'Policies'], array_column($response->json('groups'), 'label'));
        $this->assertSame(route('keys.show', $key), $response->json('groups.0.items.0.url'));
        $this->assertSame("{$permit->reference()} Repair the compressor guard", $response->json('groups.1.items.0.title'));

        $this->getJson(route('find', ['q' => 'lk70 prn']))->assertJsonPath('groups.0.label', 'Parking permits')->assertJsonPath('groups.0.items.0.title', 'LK70PRN');
        $this->getJson(route('find', ['q' => 'yd68 trg']))->assertJsonPath('groups.0.items.0.url', route('fleet.show', $van));
        $this->getJson(route('find', ['q' => $permit->reference()]))->assertJsonPath('groups.0.items.0.url', route('permits.show', $permit));
        $this->getJson(route('find', ['q' => 'c']))->assertExactJson(['groups' => []]);

        $this->get(route('find', ['q' => 'caddy']))->assertOk()->assertSee('VW Caddy')->assertSee('Fleet');
        $this->get(route('find', ['q' => 'nothing like this']))->assertOk()->assertSee('Nothing found for “nothing like this”.', false);
    }

    public function test_search_only_covers_registers_and_policies_the_person_may_see(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $security = Tag::factory()->create(['name' => 'Security']);
        $author = User::factory()->create();
        $guardsOnly = new PolicyDocument(['title' => 'Gate procedure', 'tag_id' => $security->id]);
        $guardsOnly->publish('Check every lorry at the gate.', null, $author);
        $everyone = new PolicyDocument(['title' => 'Gate etiquette']);
        $everyone->publish('Say hello at the gate.', null, $author);
        SiteKey::factory()->create(['code' => 'GATE-1', 'opens' => 'Gate padlock']);

        $clerk = User::factory()->withPermissions('policies.view')->create();
        $groups = $this->actingAs($clerk)->getJson(route('find', ['q' => 'gate']))->assertOk()->json('groups');
        $this->assertSame(['Policies'], array_column($groups, 'label'));
        $this->assertSame(['Gate etiquette'], array_column($groups[0]['items'], 'title'));
    }
}
