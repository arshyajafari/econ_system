<?php

namespace Tests\Feature;

use App\Actions\ScientificVisitorInventory\CreateScientificVisitorInventoryAction;
use App\Actions\PharmacyGiftDelivery\CreatePharmacyGiftDeliveryAction;
use App\Actions\PharmacyGiftDelivery\ReviewPharmacyGiftDeliveryAction;
use App\Actions\Visit\CancelVisitAction;
use App\Actions\Visit\CreateVisitWithSampleAction;
use App\Actions\Visit\DeleteVisitAction;
use App\Actions\Visit\ReleaseVisitSamplesInventoryAction;
use App\Models\Visit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class VisitInventoryReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cancelling_a_visit_returns_sample_quantity_to_visitor_once(): void
    {
        $ids = $this->createScientificVisitorVisit();

        $visit = Visit::query()->findOrFail($ids['visit_id']);
        app(CancelVisitAction::class)->execute($visit, app(ReleaseVisitSamplesInventoryAction::class));

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 0,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'quantity' => 5,
            'used_quantity' => 0,
            'returned_quantity' => 0,
        ]);
        $this->assertDatabaseHas('visits', [
            'id' => $ids['visit_id'],
            'status' => 'cancelled',
        ]);
        $this->assertNotNull(DB::table('visits')->where('id', $ids['visit_id'])->value('inventory_released_at'));

        // Deleting a visit after cancellation must not release the same sample twice.
        app(DeleteVisitAction::class)->execute(
            Visit::query()->findOrFail($ids['visit_id']),
            app(ReleaseVisitSamplesInventoryAction::class)
        );

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 0,
        ]);
        $this->assertDatabaseHas('inventory_batches', [
            'id' => $ids['batch_id'],
            'quantity' => 10,
        ]);
    }

    public function test_deleting_a_visit_releases_its_sample_without_changing_main_stock(): void
    {
        $ids = $this->createScientificVisitorVisit();

        app(DeleteVisitAction::class)->execute(
            Visit::query()->findOrFail($ids['visit_id']),
            app(ReleaseVisitSamplesInventoryAction::class)
        );

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 0,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'used_quantity' => 0,
            'returned_quantity' => 0,
        ]);
        $this->assertSoftDeleted('visits', ['id' => $ids['visit_id']]);
        $this->assertSoftDeleted('samples', ['id' => $ids['sample_id']]);
        $this->assertDatabaseHas('inventory_batches', [
            'id' => $ids['batch_id'],
            'quantity' => 10,
        ]);
    }

    public function test_admin_can_receive_scientific_inventory_without_becoming_a_scientific_visitor(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');

        app(CreateScientificVisitorInventoryAction::class)->execute([
            'employee_id' => $ids['employee_public_id'],
            'inventory_batch_id' => $ids['batch_public_id'],
            'quantity' => 1,
            'received_at' => now()->toDateString(),
            'description' => 'Admin scientific inventory test',
        ], User::query()->findOrFail($ids['user_id']));

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 6,
            'used_quantity' => 2,
        ]);
        $this->assertDatabaseHas('inventory_batches', [
            'id' => $ids['batch_id'],
            'quantity' => 9,
        ]);
    }

    public function test_admin_sample_visit_consumes_the_admins_allocated_inventory(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);

        $visit = app(CreateVisitWithSampleAction::class)->execute([
            'doctor_id' => $ids['doctor_public_id'],
            'visit_date' => now()->format('Y-m-d H:i:s'),
            'purpose' => 'Admin sample visit test',
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'sample_client_operation_id' => 'admin-sample-' . Str::lower(Str::random(12)),
        ], $user);

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 3,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'used_quantity' => 3,
        ]);
        $this->assertDatabaseHas('samples', [
            'visit_id' => $visit->id,
            'product_id' => $ids['product_id'],
            'quantity' => 1,
        ]);
    }

    public function test_gift_delivery_consumes_the_current_employees_allocated_inventory_once(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $now = now();
        $customerId = DB::table('customers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'CUS-' . Str::upper(Str::random(8)),
            'customer_name' => 'Gift delivery pharmacy',
            'type' => 'pharmacy',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $payload = [
            'customer_id' => DB::table('customers')->where('id', $customerId)->value('public_id'),
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_at' => $now->format('Y-m-d H:i:s'),
            'description' => 'Pharmacy gift test',
            'client_operation_id' => 'gift-' . Str::lower(Str::random(16)),
        ];

        $delivery = app(CreatePharmacyGiftDeliveryAction::class)->execute($payload, $user);
        $duplicate = app(CreatePharmacyGiftDeliveryAction::class)->execute($payload, $user);

        $this->assertSame($delivery->id, $duplicate->id);
        $this->assertDatabaseHas('pharmacy_gift_deliveries', [
            'id' => $delivery->id,
            'employee_id' => $ids['employee_id'],
            'customer_id' => $customerId,
            'product_id' => $ids['product_id'],
            'quantity' => 1,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 3,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'used_quantity' => 2,
            'gift_used_quantity' => 1,
        ]);
    }

    public function test_cancelling_a_visit_does_not_release_gift_consumption(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $now = now();
        $customerId = DB::table('customers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'CUS-' . Str::upper(Str::random(8)),
            'customer_name' => 'Gift isolation pharmacy',
            'type' => 'pharmacy',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        app(CreatePharmacyGiftDeliveryAction::class)->execute([
            'customer_id' => DB::table('customers')->where('id', $customerId)->value('public_id'),
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_at' => $now->format('Y-m-d H:i:s'),
            'client_operation_id' => 'gift-' . Str::lower(Str::random(16)),
        ], $user);

        app(CancelVisitAction::class)->execute(
            Visit::query()->findOrFail($ids['visit_id']),
            app(ReleaseVisitSamplesInventoryAction::class)
        );

        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'received_quantity' => 5,
            'used_quantity' => 1,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'used_quantity' => 0,
            'gift_used_quantity' => 1,
        ]);
    }


    public function test_approving_a_gift_request_keeps_the_reserved_quantity_consumed(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $customerId = DB::table('customers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'CUS-' . Str::upper(Str::random(8)),
            'customer_name' => 'Gift approval pharmacy',
            'type' => 'pharmacy',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $delivery = app(CreatePharmacyGiftDeliveryAction::class)->execute([
            'customer_id' => DB::table('customers')->where('id', $customerId)->value('public_id'),
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_at' => now()->format('Y-m-d H:i:s'),
            'client_operation_id' => 'gift-approve-' . Str::lower(Str::random(12)),
        ], $user);

        $approved = app(ReviewPharmacyGiftDeliveryAction::class)->approve($delivery, $user);

        $this->assertSame('approved', $approved->status);
        $this->assertSame($user->id, $approved->reviewed_by_user_id);
        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'used_quantity' => 3,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'gift_used_quantity' => 1,
        ]);
    }

    public function test_rejecting_a_gift_request_releases_its_reserved_inventory_once(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $customerId = DB::table('customers')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'CUS-' . Str::upper(Str::random(8)),
            'customer_name' => 'Gift rejection pharmacy',
            'type' => 'pharmacy',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $delivery = app(CreatePharmacyGiftDeliveryAction::class)->execute([
            'customer_id' => DB::table('customers')->where('id', $customerId)->value('public_id'),
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_at' => now()->format('Y-m-d H:i:s'),
            'client_operation_id' => 'gift-reject-' . Str::lower(Str::random(12)),
        ], $user);

        $reviewer = app(ReviewPharmacyGiftDeliveryAction::class);
        $rejected = $reviewer->reject($delivery, $user, 'Test rejection');
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Test rejection', $rejected->review_note);
        $this->assertDatabaseHas('scientific_visitor_inventories', [
            'id' => $ids['inventory_id'],
            'used_quantity' => 2,
        ]);
        $this->assertDatabaseHas('scientific_visitor_inventory_transfers', [
            'id' => $ids['transfer_id'],
            'used_quantity' => 2,
            'gift_used_quantity' => 0,
        ]);
    }


    public function test_gift_delivery_can_be_linked_to_a_doctor_and_keeps_recipient_details(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $delivery = app(CreatePharmacyGiftDeliveryAction::class)->execute([
            'center_type' => 'doctor',
            'center_source' => 'system',
            'doctor_id' => $ids['doctor_public_id'],
            'recipient_name' => 'Test Recipient',
            'recipient_role' => 'secretary',
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_on' => now()->toDateString(),
            'client_operation_id' => 'gift-doctor-' . Str::lower(Str::random(12)),
        ], $user);

        $this->assertDatabaseHas('pharmacy_gift_deliveries', [
            'id' => $delivery->id,
            'customer_id' => null,
            'doctor_id' => DB::table('doctors')->where('public_id', $ids['doctor_public_id'])->value('id'),
            'center_type' => 'doctor',
            'center_source' => 'system',
            'recipient_name' => 'Test Recipient',
            'recipient_role' => 'secretary',
            'delivered_on' => now()->toDateString(),
            'delivered_at' => now()->toDateString() . ' 00:00:00',
        ]);
    }

    public function test_gift_delivery_can_be_recorded_for_a_manual_center_without_a_customer_or_doctor_link(): void
    {
        $ids = $this->createScientificVisitorVisit('admin');
        $user = User::query()->findOrFail($ids['user_id']);
        $delivery = app(CreatePharmacyGiftDeliveryAction::class)->execute([
            'center_type' => 'doctor',
            'center_source' => 'manual',
            'manual_center_name' => 'Manual Medical Center',
            'recipient_name' => 'Office Secretary',
            'recipient_role' => 'secretary',
            'product_id' => $ids['product_public_id'],
            'quantity' => 1,
            'delivered_on' => now()->toDateString(),
            'client_operation_id' => 'gift-manual-' . Str::lower(Str::random(12)),
        ], $user);

        $this->assertDatabaseHas('pharmacy_gift_deliveries', [
            'id' => $delivery->id,
            'customer_id' => null,
            'doctor_id' => null,
            'center_type' => 'doctor',
            'center_source' => 'manual',
            'manual_center_name' => 'Manual Medical Center',
            'recipient_name' => 'Office Secretary',
            'recipient_role' => 'secretary',
            'delivered_on' => now()->toDateString(),
        ]);
    }

    private function createScientificVisitorVisit(string $role = 'scientific visitor'): array
    {
        $now = now();
        $brandId = DB::table('brands')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'BR-' . Str::upper(Str::random(8)),
            'title' => 'Inventory test brand',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $categoryId = DB::table('product_categories')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'CAT-' . Str::upper(Str::random(8)),
            'title' => 'Inventory test category',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $productId = DB::table('products')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'PRO-' . Str::upper(Str::random(8)),
            'brand_id' => $brandId,
            'product_category_id' => $categoryId,
            'title' => 'Inventory test product',
            'status' => 'active',
            'sort_order' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $employeeId = DB::table('employees')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'EMP-' . Str::upper(Str::random(8)),
            'first_name' => 'Test',
            'last_name' => 'Visitor',
            'national_code' => Str::upper(Str::random(10)),
            'phone_number' => '09' . random_int(100000000, 999999999),
            'hire_date' => $now->toDateString(),
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $user = User::query()->create([
            'employee_id' => $employeeId,
            'login' => 'visitor-' . Str::lower(Str::random(10)),
            'password' => 'password',
            'status' => 'active',
        ]);
        Role::findOrCreate($role, 'web');
        $user->assignRole($role);

        $doctorId = DB::table('doctors')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'code' => 'DOC-' . Str::upper(Str::random(8)),
            'first_name' => 'Test',
            'last_name' => 'Doctor',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $batchId = DB::table('inventory_batches')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'product_id' => $productId,
            'batch_number' => 'B-' . Str::upper(Str::random(8)),
            'quantity' => 10,
            'reserved_quantity' => 0,
            'purchase_price' => 100,
            'received_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $inventoryId = DB::table('scientific_visitor_inventories')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'employee_id' => $employeeId,
            'product_id' => $productId,
            'received_quantity' => 5,
            'used_quantity' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $transferId = DB::table('scientific_visitor_inventory_transfers')->insertGetId([
            'scientific_visitor_inventory_id' => $inventoryId,
            'inventory_batch_id' => $batchId,
            'quantity' => 5,
            'used_quantity' => 2,
            'returned_quantity' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $visitId = DB::table('visits')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'doctor_id' => $doctorId,
            'employee_id' => $employeeId,
            'visit_date' => $now,
            'status' => 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $sampleId = DB::table('samples')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'visit_id' => $visitId,
            'product_id' => $productId,
            'quantity' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return compact('visitId', 'inventoryId', 'transferId', 'batchId', 'sampleId') + [
            'user_id' => $user->id,
            'employee_id' => $employeeId,
            'employee_public_id' => DB::table('employees')->where('id', $employeeId)->value('public_id'),
            'batch_public_id' => DB::table('inventory_batches')->where('id', $batchId)->value('public_id'),
            'doctor_public_id' => DB::table('doctors')->where('id', $doctorId)->value('public_id'),
            'product_public_id' => DB::table('products')->where('id', $productId)->value('public_id'),
            'product_id' => $productId,
            'visit_id' => $visitId,
            'inventory_id' => $inventoryId,
            'transfer_id' => $transferId,
            'batch_id' => $batchId,
            'sample_id' => $sampleId,
        ];
    }
}
