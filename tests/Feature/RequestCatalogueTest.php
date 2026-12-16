<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketRequestType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RequestCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->withoutDefer();
        config(['fortvale.actions.path' => storage_path('framework/testing/no-shared-actions')]);
        $this->travelTo('2026-12-10 10:00:00');
    }

    public function test_an_admin_builds_a_form_from_one_question_a_line(): void
    {
        $admin = User::factory()->withPermissions('tickets.view', 'tickets.catalogue')->create();
        $this->actingAs($admin)->get(route('tickets.catalogue.index'))->assertOk()->assertSee('No forms yet.');

        $this->post(route('tickets.catalogue.store'), [
            'name' => 'Key request', 'category' => 'general', 'priority' => 'low', 'is_active' => '1',
            'fields' => "Which door | text | required\nWhy | long\nType | choice | Fob, Metal key | required\nNeeded by | date",
        ])->assertSessionHasNoErrors();

        $type = TicketRequestType::sole();
        // MySQL's JSON columns keep keys in their own order, so the order isn't compared.
        $this->assertEquals(['label' => 'Type', 'type' => 'choice', 'options' => ['Fob', 'Metal key'], 'required' => true], $type->fields[2]);
        $this->assertSame("Which door | text | required\nWhy | long\nType | choice | Fob, Metal key | required\nNeeded by | date", $type->fieldsAsText());

        $this->put(route('tickets.catalogue.update', $type), ['name' => 'Key request', 'category' => 'general', 'priority' => 'low', 'fields' => 'Door | colour'])
            ->assertSessionHasErrors('fields');
        $this->put(route('tickets.catalogue.update', $type), ['name' => 'Key request', 'category' => 'general', 'priority' => 'low', 'fields' => 'Type | choice | Fob'])
            ->assertSessionHasErrors('fields');

        $this->actingAs(User::factory()->withPermissions('tickets.view', 'tickets.edit')->create())
            ->get(route('tickets.catalogue.index'))->assertForbidden();
    }

    public function test_people_open_a_ticket_from_a_form_and_the_answers_go_into_it(): void
    {
        $type = TicketRequestType::factory()->create();
        $off = TicketRequestType::factory()->create(['name' => 'Old form', 'is_active' => false]);
        $person = User::factory()->create();

        $this->actingAs($person)->get(route('tickets.create'))->assertOk()->assertSee('New starter laptop')->assertDontSee('Old form');
        $this->get(route('tickets.create', ['type' => $type->id]))->assertOk()->assertSee('Who is starting')->assertSee('name="answers[2]"', false);

        $this->post(route('tickets.store'), ['request_type_id' => $type->id, 'subject' => 'New starter laptop', 'category' => 'it', 'priority' => 'normal', 'answers' => [0 => 'Jo Bloggs', 2 => 'Gaming']])
            ->assertSessionHasErrors(['answers.1', 'answers.2']);

        $this->post(route('tickets.store'), [
            'request_type_id' => $type->id, 'subject' => 'Laptop for Jo', 'category' => 'it', 'priority' => 'normal',
            'answers' => [0 => 'Jo Bloggs', 1 => '2027-01-04', 2 => 'Developer', 3 => 'yes'],
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::sole();
        $this->assertSame($type->id, $ticket->request_type_id);
        $this->assertSame("Who is starting: Jo Bloggs\nStart date: 4 Jan 2027\nLaptop: Developer\nNeeds a phone: Yes", $ticket->description);

        $this->post(route('tickets.store'), ['request_type_id' => $off->id, 'subject' => 'x', 'category' => 'it', 'priority' => 'normal', 'description' => 'x'])->assertNotFound();
    }
}
