<?php

namespace Tests\Feature;

use App\Models\ExpenseClaim;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('files');
    }

    public function test_claims_need_a_receipt_from_25_pounds_and_are_decided_by_someone_else(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $tom = User::factory()->withPermissions('expenses.view', 'expenses.create')->create(['name' => 'Tom Achebe']);
        $manager = User::factory()->withPermissions('expenses.view', 'expenses.create', 'expenses.approve')->create();

        $this->actingAs($tom)->post(route('expenses.store'), ['spent_on' => '2026-12-04', 'category' => 'parking', 'amount' => '6', 'description' => 'Car park'])
            ->assertSessionHas('status', 'Claimed £6.00 for Fri 4 Dec. It now waits for approval.');
        $this->post(route('expenses.store'), ['spent_on' => '2026-12-05', 'category' => 'accommodation', 'amount' => '89.00', 'merchant' => 'Premier Inn', 'description' => 'Hotel in Hull'])
            ->assertSessionHas('status', 'Claimed £89.00 for Sat 5 Dec. Add the receipt before it can be approved.');
        $this->post(route('expenses.store'), ['spent_on' => '2026-12-05', 'category' => 'meals', 'amount' => '12.345', 'description' => 'x'])
            ->assertSessionHasErrors(['amount' => 'Enter the amount in pounds and pence, such as 12.50.']);
        $this->post(route('expenses.store'), ['spent_on' => '2026-08-01', 'category' => 'meals', 'amount' => '5', 'description' => 'x'])
            ->assertSessionHasErrors(['spent_on' => 'Expenses have to be claimed within 90 days.']);
        [$parking, $hotel] = ExpenseClaim::orderBy('id')->get()->all();
        $this->assertSame(8900, $hotel->amount_cents);

        $this->actingAs($manager)->get(route('approvals.index'))->assertOk()->assertSee('Hotel in Hull')->assertSee('Missing');
        $this->post(route('expenses.decide', $hotel), ['decision' => 'approve'])
            ->assertSessionHasErrors(['decision' => 'Claims of £25.00 or more need a receipt before they can be approved.']);

        $this->actingAs($tom)->post(route('attachments.store', ['expense', $hotel->id]), ['files' => [UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n%receipt")]])
            ->assertSessionHasNoErrors();
        $receipt = StoredFile::where('attachable_type', 'expense')->sole();
        $this->post(route('expenses.decide', $hotel), ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($manager)->get(route('expenses.show', $hotel))->assertOk()->assertSee('receipt.pdf');
        $this->post(route('expenses.decide', $hotel), ['decision' => 'approve'])->assertSessionHas('status', 'Approved Tom Achebe’s £89.00 for Hotel in Hull.');
        $this->post(route('expenses.decide', $parking), ['decision' => 'reject', 'decision_note' => 'Use the staff car park'])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['Expense approved: £89.00 on 5 Dec', 'Expense rejected: £6.00 on 4 Dec'], $tom->notifications()->get()->pluck('data.title')->all());

        // Once decided, the receipt stays and no more can be added.
        $this->actingAs($tom)->delete(route('files.destroy', $receipt))->assertForbidden();
        $this->post(route('expenses.cancel', $hotel))->assertForbidden();
        $this->post(route('attachments.store', ['expense', $hotel->id]), ['files' => [UploadedFile::fake()->createWithContent('more.pdf', "%PDF-1.4\n%more")]])->assertForbidden();
    }

    public function test_claims_and_receipts_are_private_to_the_claimant_and_approvers(): void
    {
        $tom = User::factory()->withPermissions('expenses.view', 'expenses.create')->create();
        $sam = User::factory()->withPermissions('expenses.view', 'expenses.create')->create();
        $claim = ExpenseClaim::create(['user_id' => $tom->id, 'spent_on' => today(), 'category' => 'meals', 'amount_cents' => 900, 'description' => 'Sandwich', 'status' => 'pending']);

        $this->actingAs($tom)->post(route('expenses.store'), [
            'spent_on' => today()->toDateString(), 'category' => 'travel', 'amount' => '30', 'description' => 'Taxi',
            'receipt' => UploadedFile::fake()->createWithContent('taxi.pdf', "%PDF-1.4\n%taxi"),
        ])->assertSessionHas('status', fn (string $status): bool => str_ends_with($status, 'It now waits for approval.'));
        $receipt = StoredFile::where('attachable_type', 'expense')->sole();

        $this->actingAs($sam)->get(route('expenses.show', $claim))->assertNotFound();
        $this->get(route('files.download', $receipt))->assertNotFound();
        $this->post(route('expenses.decide', $claim), ['decision' => 'approve'])->assertForbidden();
        $this->get(route('expenses.index'))->assertOk()->assertDontSee('Sandwich');
    }

    public function test_approvers_see_monthly_totals_and_a_csv(): void
    {
        $this->travelTo('2026-12-07 10:00:00');
        $manager = User::factory()->withPermissions('expenses.view', 'expenses.approve')->create();
        $tom = User::factory()->create(['name' => 'Tom Achebe', 'email' => 'tom@example.com']);
        foreach ([['2026-11-03', 'travel', 2340, 'approved'], ['2026-11-20', 'travel', 1000, 'approved'], ['2026-11-21', 'meals', 1450, 'approved'], ['2026-11-22', 'meals', 999, 'rejected'], ['2026-12-01', 'meals', 500, 'approved']] as [$day, $category, $cents, $status]) {
            ExpenseClaim::create(['user_id' => $tom->id, 'spent_on' => $day, 'category' => $category, 'amount_cents' => $cents, 'description' => '=cmd', 'status' => $status, 'decided_by_id' => $manager->id]);
        }

        $this->actingAs($manager)->get(route('expenses.totals', ['month' => '2026-11']))->assertOk()
            ->assertSeeInOrder(['Tom Achebe', '3', '£33.40', '£14.50', '£47.90']);
        $csv = $this->get(route('expenses.totals.export', ['month' => '2026-11']))->assertOk()->streamedContent();
        $this->assertSame(4, substr_count($csv, "\n"));
        $this->assertStringContainsString("2026-11-03,\"Tom Achebe\",tom@example.com,\"Travel and fares\",,'=cmd,23.40", $csv);

        $this->actingAs(User::factory()->withPermissions('expenses.view')->create())->get(route('expenses.totals'))->assertForbidden();
    }
}
