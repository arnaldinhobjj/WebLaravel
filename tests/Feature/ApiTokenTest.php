<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Equipment;
use App\Models\Incident;
use App\Models\Tag;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_makes_a_token_and_reads_only_what_they_can_see(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $me = User::factory()->withPermissions('api.connect', 'tickets.view', 'incidents.view')->create(['name' => 'Jo Price']);
        $mine = Ticket::factory()->create(['requester_id' => $me->id, 'subject' => 'Printer jam']);
        Ticket::factory()->create(['subject' => 'Someone else’s']);
        Incident::factory()->create(['reported_by_id' => $me->id, 'title' => 'Slip in the yard']);
        Incident::factory()->create(['title' => 'Not mine']);
        Equipment::factory()->create();

        $this->actingAs($me)->get(route('settings.edit', $me))->assertSee(route('api-tokens.index'));
        $this->post(route('api-tokens.store'), ['name' => 'Power BI', 'lifetime' => '90'])->assertRedirect(route('api-tokens.index'));
        $plain = session('new_api_token');
        $this->assertStringStartsWith('fvp_', $plain);
        $token = ApiToken::sole();
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertSame(today()->addDays(90)->toDateString(), $token->expires_on->toDateString());
        $this->get(route('api-tokens.index'))->assertSee($plain);
        $this->get(route('api-tokens.index'))->assertSee('Power BI')->assertDontSee($plain);
        auth()->logout();

        $api = ['Authorization' => "Bearer {$plain}", 'Accept' => 'application/json'];
        $this->getJson(route('api.v1.me'), $api)->assertOk()->assertJsonPath('data.name', 'Jo Price')->assertJsonPath('data.permissions', fn (array $permissions): bool => in_array('api.connect', $permissions, true));
        $this->getJson(route('api.v1.tickets'), $api)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'Printer jam')->assertJsonPath('data.0.requester.name', 'Jo Price')->assertJsonPath('meta.per_page', 25);
        $this->getJson(route('api.v1.tickets.show', $mine), $api)->assertOk()->assertJsonPath('data.id', $mine->id);
        $this->getJson(route('api.v1.tickets.show', Ticket::where('subject', 'Someone else’s')->sole()), $api)->assertNotFound();
        $this->getJson(route('api.v1.incidents', ['per_page' => 500]), $api)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Slip in the yard')->assertJsonPath('meta.per_page', 100);
        $this->getJson(route('api.v1.equipment'), $api)->assertForbidden();
        $this->assertNotNull($token->fresh()->last_used_at);
    }

    public function test_revoked_expired_and_unknown_tokens_and_lost_access_get_401(): void
    {
        $me = User::factory()->withPermissions('api.connect', 'directory.view')->create();
        ['plain' => $plain, 'token' => $token] = ApiToken::issue($me, 'Script', 30);
        $api = ['Authorization' => "Bearer {$plain}"];

        $this->getJson(route('api.v1.people'), $api)->assertOk()->assertJsonStructure(['data' => [['id', 'name', 'email', 'job_title', 'department']], 'links', 'meta']);
        $this->getJson(route('api.v1.people'), ['Authorization' => 'Bearer fvp_nope'])->assertUnauthorized()
            ->assertJsonPath('message', 'A valid Fort Vale API token is needed. Make one under Settings → API tokens.');
        $this->getJson(route('api.v1.people'))->assertUnauthorized();

        $this->travel(31)->days();
        $this->getJson(route('api.v1.people'), $api)->assertUnauthorized();
        $this->travelBack();

        $me->forceFill(['deactivated_at' => now()])->save();
        $this->getJson(route('api.v1.people'), $api)->assertUnauthorized();
        $me->forceFill(['deactivated_at' => null])->save();

        // Someone else can't revoke it; its owner can.
        $this->actingAs(User::factory()->withPermissions('api.connect')->create())->delete(route('api-tokens.destroy', $token))->assertNotFound();
        $this->actingAs($me)->delete(route('api-tokens.destroy', $token))->assertSessionHas('status', 'Token “Script” revoked. Anything using it stops working now.');
        auth()->logout();
        $this->getJson(route('api.v1.people'), $api)->assertUnauthorized();
    }

    public function test_only_people_allowed_to_use_the_api_make_tokens(): void
    {
        $this->actingAs($person = User::factory()->create())->get(route('api-tokens.index'))->assertForbidden();
        $this->get(route('settings.edit', $person))->assertDontSee(route('api-tokens.index'));
        $this->post(route('api-tokens.store'), ['name' => 'x', 'lifetime' => '30'])->assertForbidden();
    }
}
