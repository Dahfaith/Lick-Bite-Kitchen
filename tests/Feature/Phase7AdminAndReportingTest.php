<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\DeliveryAssignmentStatus;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\JerseyCategory;
use App\Models\JerseyProduct;
use App\Models\JerseyVariation;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\RiderLocation;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Reporting\PlatformReportService;
use Database\Seeders\BusinessAndBranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase7AdminAndReportingTest extends TestCase
{
    use RefreshDatabase;

    private Business $kitchen;

    private Business $jersey;

    private Branch $osogbo;

    private Branch $ilesha;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            RolesAndPermissionsSeeder::class,
            BusinessAndBranchSeeder::class,
        ]);

        $this->kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $this->jersey = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $this->osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $this->ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();
    }

    private function createOrder(
        Business $business,
        Branch $branch,
        string $total,
        OrderStatus $status,
        PaymentStatus $paymentStatus,
        string $customerName = 'Test Customer',
        ?string $placedAt = null,
    ): Order {
        return Order::query()->create([
            'order_number' => strtoupper($business->code === BusinessCode::LickAndBite ? 'LB' : 'PT').'-'.strtoupper(Str::random(6)),
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'guest_tracking_token' => Str::random(40),
            'customer_name' => $customerName,
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08012345678',
            'fulfillment_method' => FulfillmentMethod::Delivery,
            'status' => $status,
            'payment_method' => PaymentMethod::Paystack,
            'payment_status' => $paymentStatus,
            'subtotal' => $total,
            'delivery_fee' => '0.00',
            'total' => $total,
            'placed_at' => $placedAt ? now()->parse($placedAt) : now(),
        ]);
    }

    private function createRider(Branch $branch): Rider
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(UserRole::DispatchRider->value);

        return Rider::query()->create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'vehicle_type' => 'Motorcycle',
            'phone' => '08090009999',
            'is_active' => true,
            'is_available' => true,
        ]);
    }

    // -------------------------------------------------------------------------
    // Phase 6 Mandatory Security & Workflow Verification Checkpoints
    // -------------------------------------------------------------------------

    public function test_checkpoint_1_rider_cannot_spoof_rider_id_or_assignment_id_for_gps_updates(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $riderA = $this->createRider($this->osogbo);
        $riderB = $this->createRider($this->osogbo);

        $orderA = $this->createOrder($this->kitchen, $this->osogbo, '12000.00', OrderStatus::Processing, PaymentStatus::Paid);
        $orderB = $this->createOrder($this->kitchen, $this->osogbo, '14000.00', OrderStatus::Processing, PaymentStatus::Paid);

        $service = app(RiderAssignmentService::class);
        $assignmentA = $service->assign($orderA, $riderA, $admin);
        $assignmentA = $service->transition($assignmentA, DeliveryAssignmentStatus::Accepted, $riderA->user);
        $assignmentA = $service->transition($assignmentA, DeliveryAssignmentStatus::PickedUp, $riderA->user);

        $assignmentB = $service->assign($orderB, $riderB, $admin);
        $assignmentB = $service->transition($assignmentB, DeliveryAssignmentStatus::Accepted, $riderB->user);
        $assignmentB = $service->transition($assignmentB, DeliveryAssignmentStatus::PickedUp, $riderB->user);

        // Rider A tries to submit GPS for Rider B's assignment by manipulating URL ID and spoofing rider_id in body
        $this->actingAs($riderA->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignmentB->id}/location", [
                'rider_id' => $riderB->id,
                'rider_assignment_id' => $assignmentB->id,
                'latitude' => 7.7827,
                'longitude' => 4.5418,
            ])
            ->assertForbidden();

        $this->assertSame(0, RiderLocation::query()->where('rider_assignment_id', $assignmentB->id)->count());

        // Rider A submits GPS on their OWN assignment while attempting to spoof rider_id = riderB->id in payload
        $this->actingAs($riderA->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignmentA->id}/location", [
                'rider_id' => $riderB->id,
                'latitude' => 7.7827,
                'longitude' => 4.5418,
            ])
            ->assertOk();

        // Stored row MUST belong strictly to Rider A, never Rider B
        $saved = RiderLocation::query()->where('rider_assignment_id', $assignmentA->id)->firstOrFail();
        $this->assertSame($riderA->id, $saved->rider_id);
    }

    public function test_checkpoint_2_failed_delivery_allows_safe_reassignment_without_duplicate_active_assignments(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $rider1 = $this->createRider($this->osogbo);
        $rider2 = $this->createRider($this->osogbo);

        $order = $this->createOrder($this->jersey, $this->osogbo, '25000.00', OrderStatus::Processing, PaymentStatus::Paid);
        $service = app(RiderAssignmentService::class);

        $first = $service->assign($order, $rider1, $admin);
        $first = $service->transition($first, DeliveryAssignmentStatus::Accepted, $rider1->user);
        $first = $service->transition($first, DeliveryAssignmentStatus::PickedUp, $rider1->user);
        $first = $service->transition($first, DeliveryAssignmentStatus::InTransit, $rider1->user);
        $first = $service->transition($first, DeliveryAssignmentStatus::Failed, $rider1->user, 'Customer unavailable');

        $this->assertSame(DeliveryAssignmentStatus::Failed, $first->status);
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);

        // Safely reassign to Rider 2
        $second = $service->assign($order->fresh(), $rider2, $admin, 'Second delivery attempt');

        $this->assertSame(DeliveryAssignmentStatus::Failed, $first->fresh()->status);
        $this->assertSame(DeliveryAssignmentStatus::Assigned, $second->status);
        $this->assertSame($rider2->id, $second->rider_id);
        $this->assertSame(
            1,
            RiderAssignment::query()
                ->where('order_id', $order->id)
                ->whereIn('status', DeliveryAssignmentStatus::activeValues())
                ->count()
        );
    }

    public function test_checkpoint_3_historical_gps_is_never_exposed_after_assignment_ends(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $rider = $this->createRider($this->osogbo);
        $order = $this->createOrder($this->kitchen, $this->osogbo, '10000.00', OrderStatus::Processing, PaymentStatus::Paid);

        $service = app(RiderAssignmentService::class);
        $assignment = $service->assign($order, $rider, $admin);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::Accepted, $rider->user);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::PickedUp, $rider->user);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::InTransit, $rider->user);

        // Record GPS coordinate while active
        $this->actingAs($rider->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7850,
                'longitude' => 4.5420,
            ])
            ->assertOk();

        // Fail the assignment -> assignment ends; customer tracking MUST NOT expose historical GPS coordinates
        $service->transition($assignment, DeliveryAssignmentStatus::Failed, $rider->user, 'Wrong gate');

        $this->getJson("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.tracking_active', false)
            ->assertJsonPath('tracking.location', null)
            ->assertJsonPath('tracking.last_updated_at', null);

        // Cancel the order -> still never exposes coordinates
        $order->update(['status' => OrderStatus::Cancelled]);

        $this->getJson("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.tracking_active', false)
            ->assertJsonPath('tracking.gps_state', 'stopped')
            ->assertJsonPath('tracking.location', null)
            ->assertJsonPath('tracking.last_updated_at', null);
    }

    // -------------------------------------------------------------------------
    // Phase 7: User Management, Privilege Escalation Prevention & Audit Logs
    // -------------------------------------------------------------------------

    public function test_user_activation_deactivation_and_privilege_escalation_protection(): void
    {
        $superAdmin = User::factory()->create(['is_active' => true]);
        $superAdmin->assignRole(UserRole::SuperAdmin->value);

        $manager = User::factory()->create(['is_active' => true]);
        $manager->assignRole(UserRole::BranchManager->value);
        // Even if explicitly granted users.manage & roles.manage, non-super-admin cannot escalate or touch super_admin
        $manager->givePermissionTo(['users.manage', 'roles.manage']);

        $staff = User::factory()->create(['is_active' => true]);
        $staff->assignRole(UserRole::Staff->value);

        $service = app(UserManagementService::class);

        // 1. Non-super-admin CANNOT assign super_admin role
        try {
            $service->assignRole($staff, UserRole::SuperAdmin, $manager);
            $this->fail('Expected AuthorizationException on privilege escalation.');
        } catch (AuthorizationException) {
            $this->assertFalse($staff->fresh()->hasRole(UserRole::SuperAdmin->value));
        }

        // 2. Non-super-admin CANNOT deactivate a super_admin
        try {
            $service->setActiveState($superAdmin, false, $manager);
            $this->fail('Expected AuthorizationException when deactivating super_admin.');
        } catch (AuthorizationException) {
            $this->assertTrue($superAdmin->fresh()->is_active);
        }

        // 3. Super-admin CANNOT deactivate themselves
        try {
            $service->setActiveState($superAdmin, false, $superAdmin);
            $this->fail('Expected ValidationException on self-deactivation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('is_active', $e->errors());
        }

        // 4. Super-admin CAN deactivate & reactivate staff, and audit logs are written
        $service->setActiveState($staff, false, $superAdmin);
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_user_id' => $superAdmin->id,
            'action' => 'user.deactivated',
            'subject_id' => $staff->id,
        ]);

        // 5. Branch assignment syncing works and logs audit entry
        $service->syncBranchAssignments($staff, [
            ['branch_id' => $this->osogbo->id, 'business_id' => $this->kitchen->id],
        ], $superAdmin);

        $this->assertDatabaseHas('branch_user', [
            'user_id' => $staff->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => $this->kitchen->id,
        ]);
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_user_id' => $superAdmin->id,
            'action' => 'user.branches_synced',
            'subject_id' => $staff->id,
        ]);
    }

    // -------------------------------------------------------------------------
    // Phase 7: Reporting Accuracy, Isolation & CSV Exports
    // -------------------------------------------------------------------------

    public function test_reporting_accuracy_date_filtering_and_cross_branch_business_isolation(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(UserRole::SuperAdmin->value);

        // Seed realistic records across both businesses and both branches
        $osgKitchenPaid = $this->createOrder($this->kitchen, $this->osogbo, '12000.00', OrderStatus::Completed, PaymentStatus::Paid, 'Ada Osogbo');
        $ilsKitchenPending = $this->createOrder($this->kitchen, $this->ilesha, '8000.00', OrderStatus::Pending, PaymentStatus::Pending, 'Tunde Ilesha');
        $osgJerseyPaid = $this->createOrder($this->jersey, $this->osogbo, '30000.00', OrderStatus::Delivered, PaymentStatus::Paid, 'Chidi Jersey');
        $this->createOrder($this->jersey, $this->ilesha, '20000.00', OrderStatus::Completed, PaymentStatus::Paid, 'Old Order', now()->subMonths(3)->toDateTimeString());

        Payment::query()->create([
            'order_id' => $osgKitchenPaid->id,
            'provider' => 'paystack',
            'reference' => 'PSK-REP-001',
            'amount' => '12000.00',
            'currency' => 'NGN',
            'status' => PaymentStatus::Paid,
            'paid_at' => now(),
        ]);

        Reservation::query()->create([
            'reference' => 'RSV-OSG-001',
            'branch_id' => $this->osogbo->id,
            'customer_name' => 'Kemi Dine',
            'customer_email' => 'kemi@example.com',
            'customer_phone' => '08033334444',
            'reservation_date' => now()->toDateString(),
            'reservation_time' => '18:00:00',
            'guest_count' => 4,
            'status' => ReservationStatus::Confirmed,
        ]);

        // Jersey inventory: 1 low-stock SKU in Osogbo, 1 out-of-stock SKU in Ilesha
        $jCat = JerseyCategory::query()->create(['business_id' => $this->jersey->id, 'name' => 'Club', 'slug' => 'club', 'is_active' => true]);
        $jProd = JerseyProduct::query()->create([
            'category_id' => $jCat->id,
            'name' => 'Arsenal Home',
            'slug' => 'arsenal-home',
            'base_price' => '30000.00',
            'is_active' => true,
        ]);
        $jVar = JerseyVariation::query()->create([
            'jersey_product_id' => $jProd->id,
            'sku' => 'ARS-HOME-L',
            'size' => 'L',
            'is_active' => true,
        ]);
        BranchInventory::query()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $jVar->id,
            'quantity' => 3,
            'reserved_quantity' => 1,
            'low_stock_threshold' => 5,
        ]);
        BranchInventory::query()->create([
            'branch_id' => $this->ilesha->id,
            'jersey_variation_id' => $jVar->id,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'low_stock_threshold' => 5,
        ]);

        $reportService = app(PlatformReportService::class);

        // 1. Super-admin current-month report excludes the 3-month-old order
        $fullReport = $reportService->buildReport($superAdmin, now()->startOfMonth(), now()->endOfDay());
        $this->assertSame(3, $fullReport['summary']['total_orders']);
        $this->assertEquals(42000.0, $fullReport['summary']['paid_revenue']);
        $this->assertEquals(8000.0, $fullReport['summary']['outstanding_total']);
        $this->assertSame(1, $fullReport['restaurant']['reservations_confirmed']);
        $this->assertSame(4, $fullReport['restaurant']['reservations_guests']);
        $this->assertSame(1, $fullReport['jersey']['low_stock_skus']);
        $this->assertSame(1, $fullReport['jersey']['out_of_stock_skus']);

        // 2. Osogbo Branch Manager sees ONLY Osogbo data (ignores Ilesha even if attempting to filter by Ilesha)
        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => null,
        ]);

        $osogboReport = $reportService->buildReport($osogboManager, now()->startOfMonth(), now()->endOfDay());
        $this->assertSame(2, $osogboReport['summary']['total_orders']);
        $this->assertEquals(42000.0, $osogboReport['summary']['paid_revenue']);
        $this->assertEquals(0.0, $osogboReport['summary']['outstanding_total']);
        $this->assertSame(0, $osogboReport['jersey']['out_of_stock_skus']);

        // 3. Restaurant Manager sees ONLY Lick & Bite Kitchen (jersey section is null)
        $restaurantManager = User::factory()->create();
        $restaurantManager->assignRole(UserRole::RestaurantManager->value);
        $restReport = $reportService->buildReport($restaurantManager, now()->startOfMonth(), now()->endOfDay());
        $this->assertNotNull($restReport['restaurant']);
        $this->assertNull($restReport['jersey']);
        $this->assertSame(2, $restReport['summary']['total_orders']);
        $this->assertEquals(12000.0, $restReport['summary']['paid_revenue']);

        // 4. Customer without reports.view gets AuthorizationException
        $customer = User::factory()->create();
        $customer->assignRole(UserRole::Customer->value);
        $this->expectException(AuthorizationException::class);
        $reportService->buildReport($customer);
    }

    public function test_csv_exports_enforce_permissions_scope_and_formula_safety(): void
    {
        $mainDomain = config('platform.main_domain');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole(UserRole::SuperAdmin->value);

        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => null,
        ]);

        $customer = User::factory()->create();
        $customer->assignRole(UserRole::Customer->value);

        // Include a formula-injection payload in customer_name to verify CSV sanitization
        $osogboOrder = $this->createOrder(
            $this->kitchen,
            $this->osogbo,
            '15000.00',
            OrderStatus::Completed,
            PaymentStatus::Paid,
            '=HYPERLINK("http://evil.test","click")'
        );
        $ileshaOrder = $this->createOrder(
            $this->kitchen,
            $this->ilesha,
            '9000.00',
            OrderStatus::Completed,
            PaymentStatus::Paid,
            'Ilesha Only Customer'
        );

        // Unauthorized customer gets 403
        $this->actingAs($customer)
            ->get("http://{$mainDomain}/admin/reports/export/orders")
            ->assertForbidden();

        // Osogbo Branch Manager gets ONLY Osogbo order and formula payload is neutralized with leading apostrophe
        $response = $this->actingAs($osogboManager)
            ->get("http://{$mainDomain}/admin/reports/export/orders");

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('content-type'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString($osogboOrder->order_number, $csv);
        $this->assertStringNotContainsString($ileshaOrder->order_number, $csv);
        $this->assertStringContainsString("'=HYPERLINK(", $csv);

        // Export action is recorded in admin_activity_logs
        $this->assertDatabaseHas('admin_activity_logs', [
            'actor_user_id' => $osogboManager->id,
            'action' => 'report.exported',
        ]);

        // Super-admin can also export rider_performance CSV
        $this->actingAs($superAdmin)
            ->get("http://{$mainDomain}/admin/reports/export/rider_performance")
            ->assertOk();
    }
}
