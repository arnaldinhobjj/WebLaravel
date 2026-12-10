<?php

namespace Tests\Feature;

use App\Models\CardTransaction;
use App\Models\CompanyCard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyCardTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_add_statement_lines_the_holder_explains_and_finance_approve(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        Storage::fake('files');
        $finance = User::factory()->withPermissions('card_transactions.view', 'card_transactions.manage')->create(['name' => 'Fiona Finance']);
        $tom = User::factory()->create(['name' => 'Tom Achebe']);
        $sam = User::factory()->create();

        $this->actingAs($finance)->post(route('company-cards.store'), ['holder_id' => $tom->id, 'name' => 'Visa', 'last_four' => '44a1'])
            ->assertSessionHasErrorsIn('card', ['last_four' => 'Give the last four digits on the card.']);
        $this->post(route('company-cards.store'), ['holder_id' => $tom->id, 'name' => 'Visa', 'last_four' => '4421', 'monthly_limit' => '1,500'])
            ->assertSessionHas('status', 'Added Visa ·· 4421 for Tom Achebe.');
        $card = CompanyCard::sole();
        $this->assertSame(150000, $card->monthly_limit_cents);

        $this->post(route('company-cards.lines.store'), ['company_card_id' => $card->id, 'statement' => "03/12/2026, Screwfix Bath, 45.99\nyesterday, Costa, 3.20\n04/12/2026, Shell, lots"])
            ->assertSessionHasErrorsIn('lines', ['statement' => 'Line 2: “yesterday” isn’t a date such as 03/12/2026.'])
            ->assertSessionHasErrorsIn('lines', ['statement' => 'Line 3: “lots” isn’t an amount such as 45.99.']);
        $this->assertSame(0, CardTransaction::count());
        $statement = "03/12/2026, Screwfix Bath, 45.99\n2026-12-04, Premier Inn, Bristol, 1,250.00\n05/12/26, Screwfix Bath, -12.50\n06/12/2026, Costa, 3.20";
        $this->post(route('company-cards.lines.store'), ['company_card_id' => $card->id, 'statement' => $statement])->assertSessionHas('status', 'Added 4 lines to Visa ·· 4421.');
        $this->post(route('company-cards.lines.store'), ['company_card_id' => $card->id, 'statement' => $statement])->assertSessionHas('status', 'Added 0 lines to Visa ·· 4421. Skipped 4 already there.');
        $this->assertSame([['Screwfix Bath', 4599], ['Premier Inn, Bristol', 125000], ['Screwfix Bath', -1250], ['Costa', 320]], CardTransaction::orderBy('id')->get()->map(fn ($line): array => [$line->merchant, $line->amount_cents])->all());
        $this->assertSame(['4 card payments to explain — On your Visa ·· 4421. Say what each was for and add the receipt.'], $tom->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());

        $hotel = CardTransaction::where('merchant', 'Premier Inn, Bristol')->sole();
        $this->actingAs($sam)->get(route('company-cards.index'))->assertOk()->assertSee('You don’t hold a company card.');
        $this->get(route('company-cards.lines.show', $hotel))->assertNotFound();
        $this->post(route('company-cards.lines.explain', $hotel), ['purpose' => 'Mine', 'category' => 'other'])->assertForbidden();

        $this->actingAs($tom)->get(route('company-cards.index'))->assertOk()->assertDontSee('Add statement lines')
            ->assertSeeInOrder(['To explain', '4', 'Spent this month', '£1,286.69', '6 Dec 2026', 'Costa', '£3.20', '5 Dec 2026', 'Screwfix Bath', '−£12.50', '4 Dec 2026', 'Premier Inn, Bristol', '£1,250.00', 'No receipt', 'Visa ·· 4421', '£1,286.69 of £1,500.00']);
        $this->post(route('company-cards.lines.explain', $hotel), ['purpose' => '', 'category' => 'mileage'])->assertSessionHasErrorsIn('explain', ['purpose' => 'Say what it was for.', 'category']);
        $this->post(route('company-cards.lines.explain', $hotel), ['purpose' => 'Two nights for the Bristol fit-out', 'category' => 'accommodation'])
            ->assertSessionHas('status', 'Explained £1,250.00 at Premier Inn, Bristol. Add the receipt so it can be approved.');

        $decide = fn (array $data) => $this->post(route('company-cards.lines.decide', $hotel), [...$data, 'explained_at' => $hotel->fresh()->explained_at->format('Y-m-d H:i:s')]);
        $this->actingAs($finance)->get(route('company-cards.lines.show', $hotel))->assertSee('name="explained_at" value="2026-12-10 10:00:00"', false);
        $decide(['decision' => 'approve'])
            ->assertSessionHasErrorsIn('decide', ['decision' => 'Payments of £25.00 or more need a receipt before they can be approved.']);
        $decide(['decision' => 'query'])->assertSessionHasErrorsIn('decide', ['query_note' => 'Say what you need to know.']);
        $decide(['decision' => 'query', 'query_note' => 'Was breakfast included?'])->assertSessionHas('status', 'Queried £1,250.00 at Premier Inn, Bristol.');
        $this->assertContains('Card payment queried: £1,250.00 at Premier Inn, Bristol — Fiona Finance: Was breakfast included?', $tom->fresh()->notifications->map(fn ($bell): string => $bell->data['title'].' — '.$bell->data['detail'])->all());
        $decide(['decision' => 'approve'])->assertStatus(409);

        $this->actingAs($tom)->post(route('attachments.store', ['card_transaction', $hotel->id]), ['files' => [UploadedFile::fake()->createWithContent('invoice.pdf', "%PDF-1.4\n%hotel")]])->assertRedirect();
        $this->post(route('company-cards.lines.explain', $hotel), ['purpose' => 'Two nights, room only', 'category' => 'accommodation'])->assertSessionHas('status', 'Explained £1,250.00 at Premier Inn, Bristol.');
        $this->actingAs($finance)->get(route('company-cards.index'))->assertSeeInOrder(['To approve', '1', 'Premier Inn, Bristol', 'Two nights, room only', 'To approve']);
        $decide(['decision' => 'approve'])->assertSessionHas('status', 'Approved £1,250.00 at Premier Inn, Bristol.');
        $this->assertSame(['approved', $finance->id], [$hotel->fresh()->status, $hotel->fresh()->decided_by_id]);

        $this->actingAs($tom)->post(route('company-cards.lines.explain', $hotel), ['purpose' => 'Changed', 'category' => 'other'])->assertForbidden();
        $this->post(route('attachments.store', ['card_transaction', $hotel->id]), ['files' => [UploadedFile::fake()->createWithContent('more.pdf', "%PDF-1.4\n%more")]])->assertForbidden();
    }

    public function test_identical_payments_on_one_statement_are_all_kept_and_not_added_again(): void
    {
        $finance = User::factory()->withPermissions('card_transactions.view', 'card_transactions.manage')->create();
        $card = CompanyCard::create(['holder_id' => User::factory()->create()->id, 'name' => 'Visa', 'last_four' => '4421']);
        $lines = fn (string $statement) => $this->actingAs($finance)->post(route('company-cards.lines.store'), ['company_card_id' => $card->id, 'statement' => $statement]);

        $lines("06/12/2026, Costa, 3.20\n06/12/2026, Costa, 3.20")->assertSessionHas('status', 'Added 2 lines to Visa ·· 4421.');
        $lines("06/12/2026, Costa, 3.20\n06/12/2026, Costa, 3.20")->assertSessionHas('status', 'Added 0 lines to Visa ·· 4421. Skipped 2 already there.');
        $lines("06/12/2026, Costa, 3.20\n06/12/2026, Costa, 3.20\n06/12/2026, Costa, 3.20\n07/12/2026, Costa, 3.20")->assertSessionHas('status', 'Added 2 lines to Visa ·· 4421. Skipped 2 already there.');
        $this->assertSame(['2026-12-06' => 3, '2026-12-07' => 1], CardTransaction::all()->countBy(fn (CardTransaction $line): string => $line->spent_on->toDateString())->sortKeys()->all());
    }

    public function test_a_line_explained_again_after_finance_opened_it_is_not_approved_unread(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $finance = User::factory()->withPermissions('card_transactions.view', 'card_transactions.manage')->create();
        $tom = User::factory()->create();
        $card = CompanyCard::create(['holder_id' => $tom->id, 'name' => 'Visa', 'last_four' => '4421']);
        $line = CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => today(), 'merchant' => 'Costa', 'amount_cents' => 320, 'status' => 'unexplained']);
        $this->actingAs($tom)->post(route('company-cards.lines.explain', $line), ['purpose' => 'Coffee with a client', 'category' => 'meals'])->assertSessionHas('status');
        $this->actingAs($finance)->get(route('company-cards.lines.show', $line))->assertSee('Coffee with a client');
        $shown = $line->fresh()->explained_at->format('Y-m-d H:i:s');

        $this->travel(1)->minutes();
        $this->actingAs($tom)->post(route('company-cards.lines.explain', $line), ['purpose' => 'Coffee for me', 'category' => 'meals'])->assertSessionHas('status');
        $this->actingAs($finance)->post(route('company-cards.lines.decide', $line), ['decision' => 'approve', 'explained_at' => $shown])->assertStatus(409);
        $this->assertSame('explained', $line->fresh()->status);

        $this->post(route('company-cards.lines.decide', $line), ['decision' => 'approve', 'explained_at' => $line->fresh()->explained_at->format('Y-m-d H:i:s')])->assertSessionHas('status', 'Approved £3.20 at Costa.');
    }

    public function test_nobody_approves_a_payment_on_their_own_card(): void
    {
        $finance = User::factory()->withPermissions('card_transactions.view', 'card_transactions.manage')->create();
        $card = CompanyCard::create(['holder_id' => $finance->id, 'name' => 'Amex', 'last_four' => '1009']);
        $line = CardTransaction::create(['company_card_id' => $card->id, 'spent_on' => today(), 'merchant' => 'Trainline', 'amount_cents' => 1800, 'purpose' => 'Train to London', 'category' => 'travel', 'status' => 'explained']);

        $this->actingAs($finance)->get(route('company-cards.lines.show', $line))->assertOk()->assertDontSee('Query it');
        $this->post(route('company-cards.lines.decide', $line), ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('explained', $line->fresh()->status);
    }
}
