<?php

namespace Tests\Feature;

use App\Models\PettyCashTin;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PettyCashTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        return User::factory()->withPermissions('petty_cash.view', 'petty_cash.edit')->create(['name' => 'Priya Natarajan']);
    }

    public function test_spends_top_ups_and_counts_keep_the_balance(): void
    {
        Storage::fake('files');
        $this->actingAs($this->cashier())->post(route('petty-cash.store'), ['name' => 'Reception tin', 'float' => '100.00'])
            ->assertSessionHas('status', 'Reception tin starts with £100.00.');
        $tin = PettyCashTin::sole();

        $this->post(route('petty-cash.spend', $tin), ['amount' => '12.50', 'description' => 'Milk', 'entry_on' => today()->toDateString(), 'receipt' => UploadedFile::fake()->createWithContent('milk.pdf', "%PDF-1.4\n%milk")])
            ->assertSessionHas('status', 'Spent £12.50 on Milk.');
        $this->post(route('petty-cash.spend', $tin), ['amount' => '7.50', 'description' => 'Stamps', 'entry_on' => today()->toDateString()]);
        $this->assertSame(8000, $tin->balanceCents());
        $receipt = StoredFile::where('attachable_type', 'petty_cash')->sole();
        $this->assertSame('milk.pdf', $receipt->name);

        $this->post(route('petty-cash.count', $tin), ['counted' => '78.00'])->assertSessionHas('status', 'Counted £78.00. £2.00 short.');
        $this->assertSame(7800, $tin->balanceCents());
        $this->post(route('petty-cash.top-up', $tin), ['amount' => '22.00'])->assertSessionHas('status', 'Topped up by £22.00.');
        $this->post(route('petty-cash.count', $tin), ['counted' => '100'])->assertSessionHas('status', 'Counted £100.00. It matches.');

        $this->get(route('petty-cash.show', $tin))->assertOk()
            ->assertSeeInOrder(['Counted', 'Matched', 'Topped up', 'Counted', '£2.00 short', 'Spent', 'Stamps', 'No receipt', 'Spent', 'Milk', 'milk.pdf', 'Opening float']);
        $this->get(route('petty-cash.index'))->assertSee('£100.00')->assertSee('Matched');
    }

    public function test_a_tin_cannot_pay_out_more_than_it_holds_or_large_amounts(): void
    {
        $this->actingAs($this->cashier())->post(route('petty-cash.store'), ['name' => 'Workshop tin', 'float' => '50']);
        $tin = PettyCashTin::sole();

        $this->post(route('petty-cash.spend', $tin), ['amount' => '60.00', 'description' => 'Drill bits', 'entry_on' => today()->toDateString()])
            ->assertSessionHasErrorsIn('spend', ['amount' => 'There isn’t that much in the tin. Top it up first.']);
        $this->post(route('petty-cash.spend', $tin), ['amount' => '150.00', 'description' => 'Drill', 'entry_on' => today()->toDateString()])
            ->assertSessionHasErrorsIn('spend', ['amount' => 'Petty cash is for up to £100.00; claim larger amounts as an expense.']);
        $this->assertSame(5000, $tin->balanceCents());
    }

    public function test_receipts_and_tins_are_for_the_right_people(): void
    {
        $this->actingAs($this->cashier())->post(route('petty-cash.store'), ['name' => 'Reception tin', 'float' => '50']);
        $tin = PettyCashTin::sole();

        $this->actingAs(User::factory()->create())->get(route('petty-cash.index'))->assertForbidden();
        $viewer = User::factory()->withPermissions('petty_cash.view')->create();
        $this->actingAs($viewer)->get(route('petty-cash.show', $tin))->assertOk()->assertDontSee('Record spend');
        $this->post(route('petty-cash.spend', $tin), ['amount' => '1', 'description' => 'x', 'entry_on' => today()->toDateString()])->assertForbidden();
    }
}
