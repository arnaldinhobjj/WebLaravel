<?php

namespace Tests\Feature;

use App\Models\StockBatch;
use App\Models\StockItem;
use App\Models\Tag;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockBatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_batches_are_booked_in_used_first_expiry_first_moved_and_disposed_of(): void
    {
        $this->travelTo('2026-12-10 10:00:00');
        $main = Warehouse::factory()->create(['name' => 'Main store']);
        $van = Warehouse::factory()->create(['name' => 'Van stock']);
        $sealant = StockItem::factory()->create(['name' => 'Fire sealant', 'unit' => 'tubes', 'min_level' => 0]);
        $stores = User::factory()->withPermissions('stock.view', 'stock.adjust')->create();
        $batches = fn (): array => StockBatch::where('quantity', '>', 0)->orderBy('warehouse_id')->orderBy('expires_on')->get()
            ->map(fn (StockBatch $batch): string => "{$batch->warehouse->name} {$batch->lot_number} {$batch->quantity}")->all();

        $this->actingAs($stores)->post(route('stock.batches.store', $sealant), ['warehouse_id' => $main->id, 'quantity' => 10, 'lot_number' => 'L-OLD', 'expires_on' => '2026-12-01'])
            ->assertSessionHasErrorsIn('batch', ['expires_on' => 'That batch has already expired; don’t book it in.']);
        $this->post(route('stock.batches.store', $sealant), ['warehouse_id' => $main->id, 'quantity' => 10, 'lot_number' => 'L-LATE', 'expires_on' => '2027-06-30'])
            ->assertSessionHas('status', 'Booked in 10 tubes from batch L-LATE.');
        $this->post(route('stock.batches.store', $sealant), ['warehouse_id' => $main->id, 'quantity' => 6, 'lot_number' => 'L-SOON', 'expires_on' => '2026-12-20']);
        $this->post(route('stock.batches.store', $sealant), ['warehouse_id' => $main->id, 'quantity' => 4, 'lot_number' => 'L-SOON', 'expires_on' => '2026-12-20']);
        $sealant->record('in', $main->id, 5, null, 'Found on a shelf', $stores);
        $this->assertSame(25, $sealant->levels()->where('warehouse_id', $main->id)->value('quantity'));
        $this->assertSame(['Main store L-SOON 10', 'Main store L-LATE 10'], $batches());

        // Out uses the batch that expires first; a move takes batches with it.
        $sealant->record('out', $main->id, 4, null, 'Fire door repairs', $stores);
        $sealant->record('move', $main->id, 8, $van->id, null, $stores);
        $this->assertSame(['Main store L-LATE 8', 'Van stock L-SOON 6', 'Van stock L-LATE 2'], $batches());

        // Counting down to fewer than are batched uses up the first to expire.
        $sealant->record('count', $main->id, 5, null, null, $stores);
        $this->assertSame(['Main store L-LATE 5', 'Van stock L-SOON 6', 'Van stock L-LATE 2'], $batches());

        $this->get(route('stock.show', $sealant))->assertOk()->assertSeeInOrder(['Batches', 'L-SOON', 'Van stock', '20 Dec 2026', 'in 10 days', '6', 'L-LATE']);
        $this->get(route('stock.batches.expiring'))->assertOk()->assertSee('L-SOON')->assertDontSee('L-LATE');

        $this->travelTo('2026-12-21 09:00:00');
        $soon = StockBatch::where('lot_number', 'L-SOON')->where('warehouse_id', $van->id)->sole();
        $this->post(route('stock.batches.dispose', $soon))->assertSessionHas('status', 'Took 6 tubes of batch L-SOON out of stock.');
        $this->assertSame(['Main store L-LATE 5', 'Van stock L-LATE 2'], $batches());
        $this->assertSame(2, $sealant->levels()->where('warehouse_id', $van->id)->value('quantity'));
        $this->assertSame('Expired: batch L-SOON', $sealant->movements()->first()->reason);
        $this->post(route('stock.batches.dispose', $soon))->assertSessionHasErrorsIn('dispose'.$soon->id, ['reason' => 'Nothing is left of this batch.']);
    }

    public function test_only_those_who_adjust_stock_book_in_or_dispose_of_batches(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $item = StockItem::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $batch = StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'L1', 'expires_on' => today()->addDays(3), 'quantity' => 2, 'received_on' => today()]);

        $this->actingAs(User::factory()->withPermissions('stock.view')->create())->get(route('stock.show', $item))->assertOk()->assertSee('L1')->assertDontSee('Dispose of')->assertDontSee('Book in batch');
        $this->post(route('stock.batches.store', $item), ['warehouse_id' => $warehouse->id, 'quantity' => 1, 'lot_number' => 'L2', 'expires_on' => today()->addYear()->toDateString()])->assertForbidden();
        $this->post(route('stock.batches.dispose', $batch))->assertForbidden();
    }

    public function test_disposing_of_a_batch_locks_the_stock_level_before_the_batch(): void
    {
        $item = StockItem::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $item->levels()->create(['warehouse_id' => $warehouse->id, 'quantity' => 2]);
        $batch = StockBatch::create(['stock_item_id' => $item->id, 'warehouse_id' => $warehouse->id, 'lot_number' => 'L1', 'expires_on' => today()->addDays(3), 'quantity' => 2, 'received_on' => today()]);
        $this->actingAs(User::factory()->withPermissions('stock.view', 'stock.adjust')->create());
        $connection = DB::connection($batch->getConnectionName());
        $outside = $connection->transactionLevel();
        $queries = [];
        $connection->listen(function (QueryExecuted $query) use (&$queries, $connection): void {
            $queries[] = [$connection->transactionLevel(), strtolower($query->sql)];
        });

        $this->post(route('stock.batches.dispose', $batch))->assertSessionHas('status');

        // Goods out locks the level and then the batches, so disposal must take them in the same order.
        $find = fn (string $table): int|false => collect($queries)->search(fn (array $q): bool => $q[0] > $outside && preg_match('/^select\b.*\bfrom\W+'.$table.'\b/', $q[1]) === 1);
        $this->assertIsInt($find('stock_levels'));
        $this->assertLessThan($find('stock_batches'), $find('stock_levels'));
        $this->assertSame(0, $batch->refresh()->quantity);
    }
}
