<?php

namespace Tests\Feature;

use App\Models\AiConversation;
use App\Models\ApiToken;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
use App\Models\DeletedRecord;
use App\Models\ExitInterview;
use App\Models\Inspection;
use App\Models\InspectionItem;
use App\Models\LeaverChecklist;
use App\Models\Shipment;
use App\Models\Supplier;
use App\Models\SupplierCertificate;
use App\Models\Tag;
use App\Models\User;
use App\Support\CustomFields;
use App\Support\RecycleBin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecycleBinTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_deleted_record_comes_back_with_what_was_deleted_and_unlinked_with_it(): void
    {
        Tag::everyone()->update(['permissions' => []]);
        $buyer = User::factory()->withPermissions('suppliers.view', 'suppliers.delete')->create();
        $admin = User::factory()->withPermissions('recycle_bin.manage')->create();
        $supplier = Supplier::factory()->blocked()->create(['name' => 'Cheapo Electrical']);
        $certificate = SupplierCertificate::create(['supplier_id' => $supplier->id, 'type' => 'insurance', 'reference' => 'PL-77', 'expires_on' => '2027-06-30']);
        $shipment = Shipment::factory()->create(['supplier_id' => $supplier->id]);

        $this->actingAs($buyer)->delete(route('suppliers.destroy', $supplier))->assertRedirect(route('suppliers.index'));
        $this->assertModelMissing($certificate);
        $this->assertNull($shipment->fresh()->supplier_id);

        $this->get(route('recycle-bin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('recycle-bin.index'))->assertOk()->assertSee('Cheapo Electrical')->assertSee($buyer->name);

        $deleted = DeletedRecord::sole();
        $this->post(route('recycle-bin.restore', $deleted))->assertSessionHas('status', 'Supplier “Cheapo Electrical” is back.');

        $this->assertSame('Cheapo Electrical', Supplier::findOrFail($supplier->id)->name);
        $this->assertSame('PL-77', SupplierCertificate::findOrFail($certificate->id)->reference);
        $this->assertSame($supplier->id, $shipment->fresh()->supplier_id);
        $this->assertModelMissing($deleted);
    }

    public function test_it_wont_overwrite_a_record_and_doesnt_keep_secrets(): void
    {
        $admin = User::factory()->withPermissions('recycle_bin.manage')->create();
        $supplier = Supplier::factory()->create(['name' => 'Nordic Fixings']);
        $supplier->delete();
        Supplier::factory()->create(['id' => $supplier->id]);

        $this->actingAs($admin)->post(route('recycle-bin.restore', DeletedRecord::sole()))->assertSessionHasErrors('restore');

        ['token' => $token] = ApiToken::issue($admin, 'Script', 30);
        $token->delete();
        $this->assertSame(1, DeletedRecord::count());

        $this->delete(route('recycle-bin.destroy', DeletedRecord::sole()))->assertSessionHas('status', 'Deleted for good.');
        $this->assertSame(0, DeletedRecord::count());
    }

    public function test_a_row_reached_two_ways_is_copied_once_so_it_can_come_back(): void
    {
        $inspector = User::factory()->create();
        $inspection = Inspection::create(['title' => 'Weekly walk', 'user_id' => $inspector->id]);
        $question = InspectionItem::create(['inspection_id' => $inspection->id, 'position' => 1, 'question' => 'Exits clear?']);
        $followUp = InspectionItem::create(['inspection_id' => $inspection->id, 'position' => 2, 'question' => 'Which exit?', 'parent_id' => $question->id]);

        $inspection->delete();
        $this->assertNull(RecycleBin::restore(DeletedRecord::sole()));

        $this->assertSame($question->id, InspectionItem::findOrFail($followUp->id)->parent_id);
        $this->assertSame(2, InspectionItem::where('inspection_id', $inspection->id)->count());
    }

    public function test_private_chats_are_not_kept(): void
    {
        $person = User::factory()->create();
        AiConversation::create(['user_id' => $person->id, 'title' => 'Private question'])->delete();

        $this->assertSame(0, DeletedRecord::count());
    }

    public function test_deleting_for_good_also_drops_custom_field_values(): void
    {
        $admin = User::factory()->withPermissions('recycle_bin.manage')->create();
        $supplier = Supplier::factory()->create();
        $field = CustomField::create(['area' => 'suppliers', 'label' => 'VAT number', 'type' => 'text']);
        CustomFields::save('suppliers', $supplier, [$field->id => 'GB123']);

        $supplier->delete();
        $this->assertSame(1, CustomFieldValue::count());

        $this->actingAs($admin)->delete(route('recycle-bin.destroy', DeletedRecord::sole()));
        $this->assertSame(0, CustomFieldValue::count());
    }

    public function test_access_and_confidential_rows_never_go_in_the_bin(): void
    {
        Tag::factory()->create(['name' => 'Webhook admins'])->delete();
        $this->assertSame(0, DeletedRecord::count());

        $leaver = User::factory()->create();
        $checklist = LeaverChecklist::create(['user_id' => $leaver->id, 'leaves_on' => '2027-01-31']);
        ExitInterview::create(['leaver_checklist_id' => $checklist->id, 'held_on' => '2027-01-20', 'reasons' => ['pay'], 'would_return' => 'maybe', 'comments' => 'Private feedback']);
        $checklist->delete();

        $kept = DeletedRecord::sole();
        $this->assertFalse($kept->is_complete);
        $this->assertStringNotContainsString('Private feedback', json_encode($kept->snapshot));
    }
}
