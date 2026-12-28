<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\DeliveryAssignmentStatus;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\RiderAssignments\RiderAssignmentResource;
use App\Filament\Resources\Riders\RiderResource;
use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderLocation;
use App\Models\User;
use App\Notifications\DeliveryEventNotification;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Delivery\RiderLocationService;
use Database\Seeders\BusinessAndBranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase6DispatchAndTrackingTest extends TestCase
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
        ?User $customer = null,
        FulfillmentMethod $fulfillment = FulfillmentMethod::Delivery,
        OrderStatus $status = OrderStatus::Processing,
    ): Order {
        return Order::query()->create([
            'order_number' => strtoupper($business->code === BusinessCode::LickAndBite ? 'LB' : 'PT').'-'.strtoupper(Str::random(6)),
            'business_id' => $business->id,
            'branch_id' => $branch->id,
            'user_id' => $customer?->id,
            'guest_tracking_token' => Str::random(40),
            'customer_name' => $customer?->name ?? 'Guest Customer',
            'customer_email' => $customer?->email ?? 'guest@example.com',
            'customer_phone' => '08012345678',
            'fulfillment_method' => $fulfillment,
            'delivery_address_snapshot' => [
                'address_line_1' => '12 Alekuwodo Road',
                'landmark' => 'Near Stadium',
                'city' => $branch->city,
            ],
            'status' => $status,
            'payment_method' => PaymentMethod::Paystack,
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => '15000.00',
            'delivery_fee' => '1500.00',
            'total' => '16500.00',
            'placed_at' => now(),
        ]);
    }

    private function createRider(Branch $branch, ?Business $business = null, bool $active = true, bool $available = true): Rider
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole(UserRole::DispatchRider->value);

        return Rider::query()->create([
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'business_id' => $business?->id,
            'vehicle_type' => 'Motorcycle',
            'plate_number' => 'OSG-401AA',
            'phone' => '08090001111',
            'is_active' => $active,
            'is_available' => $available,
        ]);
    }

    public function test_rider_portal_permissions_and_availability_toggle(): void
    {
        $mainDomain = config('platform.main_domain');

        // Customer cannot access /rider
        $customer = User::factory()->create();
        $customer->assignRole(UserRole::Customer->value);

        $this->actingAs($customer)
            ->get("http://{$mainDomain}/rider")
            ->assertForbidden();

        // Inactive rider profile is blocked
        $inactiveRider = $this->createRider($this->osogbo, null, active: false);
        $this->actingAs($inactiveRider->user)
            ->get("http://{$mainDomain}/rider")
            ->assertForbidden();

        // Active rider can access portal and toggle availability
        $rider = $this->createRider($this->osogbo);
        $this->actingAs($rider->user)
            ->get("http://{$mainDomain}/rider")
            ->assertOk();

        $this->actingAs($rider->user)
            ->patch("http://{$mainDomain}/rider/availability")
            ->assertRedirect();

        $this->assertFalse($rider->fresh()->is_available);
    }

    public function test_manual_assignment_reassignment_and_shared_dispatch_for_both_businesses(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $customer = User::factory()->create();
        $kitchenOrder = $this->createOrder($this->kitchen, $this->osogbo, $customer);
        $jerseyOrder = $this->createOrder($this->jersey, $this->osogbo, $customer);

        $rider1 = $this->createRider($this->osogbo); // Shared across both businesses
        $rider2 = $this->createRider($this->osogbo);

        $service = app(RiderAssignmentService::class);

        // Assign same shared rider to both a kitchen order and a jersey order
        $a1 = $service->assign($kitchenOrder, $rider1, $admin);
        $a2 = $service->assign($jerseyOrder, $rider1, $admin);

        $this->assertSame(DeliveryAssignmentStatus::Assigned, $a1->status);
        $this->assertSame(DeliveryAssignmentStatus::Assigned, $a2->status);
        $this->assertSame(OrderStatus::AssignedToRider, $kitchenOrder->fresh()->status);
        $this->assertSame(OrderStatus::AssignedToRider, $jerseyOrder->fresh()->status);

        // Reassign kitchen order to rider2 -> cancels a1, creates active assignment for rider2
        $a1Reassigned = $service->assign($kitchenOrder, $rider2, $admin, 'Rider 1 flat tyre');

        $this->assertSame(DeliveryAssignmentStatus::Cancelled, $a1->fresh()->status);
        $this->assertSame($rider2->id, $a1Reassigned->rider_id);
        $this->assertSame(DeliveryAssignmentStatus::Assigned, $a1Reassigned->status);

        Notification::assertSentTo($rider1->user, DeliveryEventNotification::class);
        Notification::assertSentTo($rider2->user, DeliveryEventNotification::class);
        Notification::assertSentTo($customer, DeliveryEventNotification::class);
    }

    public function test_invalid_assignment_attempts_are_rejected(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $service = app(RiderAssignmentService::class);

        $osogboRider = $this->createRider($this->osogbo);
        $ileshaRider = $this->createRider($this->ilesha);
        $unavailableRider = $this->createRider($this->osogbo, null, active: true, available: false);
        $kitchenOnlyRider = $this->createRider($this->osogbo, $this->kitchen);

        // 1. Pickup order cannot be assigned
        $pickupOrder = $this->createOrder($this->kitchen, $this->osogbo, null, FulfillmentMethod::Pickup);
        try {
            $service->assign($pickupOrder, $osogboRider, $admin);
            $this->fail('Expected ValidationException for pickup order.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order_id', $e->errors());
        }

        // 2. Wrong branch rider rejected
        $osogboOrder = $this->createOrder($this->kitchen, $this->osogbo);
        try {
            $service->assign($osogboOrder, $ileshaRider, $admin);
            $this->fail('Expected ValidationException for cross-branch rider.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rider_id', $e->errors());
        }

        // 3. Unavailable rider rejected
        try {
            $service->assign($osogboOrder, $unavailableRider, $admin);
            $this->fail('Expected ValidationException for unavailable rider.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rider_id', $e->errors());
        }

        // 4. Business-restricted rider rejected for other business
        $jerseyOrder = $this->createOrder($this->jersey, $this->osogbo);
        try {
            $service->assign($jerseyOrder, $kitchenOnlyRider, $admin);
            $this->fail('Expected ValidationException for cross-business rider.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('rider_id', $e->errors());
        }
    }

    public function test_business_and_branch_isolation_for_riders_and_assignments(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $osogboRider = $this->createRider($this->osogbo);
        $ileshaRider = $this->createRider($this->ilesha);

        $osogboKitchenOrder = $this->createOrder($this->kitchen, $this->osogbo);
        $osogboJerseyOrder = $this->createOrder($this->jersey, $this->osogbo);
        $ileshaKitchenOrder = $this->createOrder($this->kitchen, $this->ilesha);

        $service = app(RiderAssignmentService::class);
        $osogboKitchenAssignment = $service->assign($osogboKitchenOrder, $osogboRider, $admin);
        $osogboJerseyAssignment = $service->assign($osogboJerseyOrder, $osogboRider, $admin);
        $ileshaKitchenAssignment = $service->assign($ileshaKitchenOrder, $ileshaRider, $admin);

        // Osogbo Branch Manager (both businesses at Osogbo only)
        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => null,
        ]);

        $this->actingAs($osogboManager);
        $visibleRiderIds = RiderResource::getEloquentQuery()->pluck('id')->all();
        $visibleAssignmentIds = RiderAssignmentResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($osogboRider->id, $visibleRiderIds);
        $this->assertNotContains($ileshaRider->id, $visibleRiderIds);
        $this->assertContains($osogboKitchenAssignment->id, $visibleAssignmentIds);
        $this->assertContains($osogboJerseyAssignment->id, $visibleAssignmentIds);
        $this->assertNotContains($ileshaKitchenAssignment->id, $visibleAssignmentIds);

        // Restaurant Manager sees ONLY Lick & Bite assignments (never Pitch & Thread)
        $restaurantManager = User::factory()->create();
        $restaurantManager->assignRole(UserRole::RestaurantManager->value);
        $this->actingAs($restaurantManager);

        $restaurantAssignmentIds = RiderAssignmentResource::getEloquentQuery()->pluck('id')->all();
        $this->assertContains($osogboKitchenAssignment->id, $restaurantAssignmentIds);
        $this->assertContains($ileshaKitchenAssignment->id, $restaurantAssignmentIds);
        $this->assertNotContains($osogboJerseyAssignment->id, $restaurantAssignmentIds);
    }

    public function test_rider_lifecycle_transitions_authorization_and_duplicate_notification_prevention(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $customer = User::factory()->create();
        $order = $this->createOrder($this->kitchen, $this->osogbo, $customer);

        $assignedRider = $this->createRider($this->osogbo);
        $otherRider = $this->createRider($this->osogbo);

        $assignment = app(RiderAssignmentService::class)->assign($order, $assignedRider, $admin);
        Notification::fake(); // Reset after initial assignment notification

        // Another rider cannot view or update this delivery
        $this->actingAs($otherRider->user)
            ->get("http://{$mainDomain}/rider/deliveries/{$assignment->id}")
            ->assertForbidden();

        $this->actingAs($otherRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'accepted'])
            ->assertForbidden();

        // Assigned rider progresses: accepted -> picked_up -> in_transit -> delivered
        $this->actingAs($assignedRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'accepted'])
            ->assertRedirect();

        $this->actingAs($assignedRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'picked_up'])
            ->assertRedirect();

        // Duplicate retry of picked_up must NOT send a duplicate notification
        $this->actingAs($assignedRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'picked_up'])
            ->assertRedirect();

        Notification::assertSentToTimes($customer, DeliveryEventNotification::class, 1);

        $this->actingAs($assignedRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'in_transit'])
            ->assertRedirect();

        $this->assertSame(OrderStatus::OutForDelivery, $order->fresh()->status);

        $this->actingAs($assignedRider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", ['status' => 'delivered'])
            ->assertRedirect();

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->assertNotNull($assignment->fresh()->delivered_at);
    }

    public function test_failed_delivery_attempt_requires_reason_and_alerts_branch_managers(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $customer = User::factory()->create();
        $order = $this->createOrder($this->jersey, $this->osogbo, $customer);
        $rider = $this->createRider($this->osogbo);

        $service = app(RiderAssignmentService::class);
        $assignment = $service->assign($order, $rider, $admin);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::Accepted, $rider->user);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::PickedUp, $rider->user);
        $service->transition($assignment, DeliveryAssignmentStatus::InTransit, $rider->user);

        Notification::fake();

        // Missing failure_reason fails validation
        $this->actingAs($rider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", [
                'status' => 'failed',
            ])
            ->assertSessionHasErrors('failure_reason');

        // Submitting with reason succeeds and returns order to processing for reassignment
        $this->actingAs($rider->user)
            ->patch("http://{$mainDomain}/rider/deliveries/{$assignment->id}/status", [
                'status' => 'failed',
                'failure_reason' => 'Customer phone switched off after 3 attempts',
            ])
            ->assertRedirect();

        $this->assertSame(DeliveryAssignmentStatus::Failed, $assignment->fresh()->status);
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status);
        Notification::assertSentTo($customer, DeliveryEventNotification::class);
        Notification::assertSentTo($admin, DeliveryEventNotification::class);
    }

    public function test_gps_tracking_live_stale_unavailable_and_stopped_states_with_customer_isolation(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $ownerCustomer = User::factory()->create();
        $otherCustomer = User::factory()->create();

        $order = $this->createOrder($this->kitchen, $this->osogbo, $ownerCustomer);
        $rider = $this->createRider($this->osogbo);
        $otherRider = $this->createRider($this->osogbo);

        // Other customer cannot access owner's authenticated tracking endpoint
        $this->actingAs($otherCustomer)
            ->getJson("http://{$mainDomain}/orders/{$order->id}/tracking")
            ->assertForbidden();

        // Kitchen tracking token must not resolve on jersey subdomain
        $this->getJson("http://{$jerseyDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertNotFound();

        $service = app(RiderAssignmentService::class);
        $assignment = $service->assign($order, $rider, $admin);
        $service->transition($assignment, DeliveryAssignmentStatus::Accepted, $rider->user);

        // Before pickup, GPS submission is rejected (422)
        $this->actingAs($rider->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7827,
                'longitude' => 4.5418,
            ])
            ->assertStatus(422);

        $service->transition($assignment, DeliveryAssignmentStatus::PickedUp, $rider->user);
        $service->transition($assignment, DeliveryAssignmentStatus::InTransit, $rider->user);

        // Missing/denied GPS before any ping -> honestly reports 'unavailable'
        $this->actingAs($ownerCustomer)
            ->getJson("http://{$mainDomain}/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.tracking_active', true)
            ->assertJsonPath('tracking.gps_state', 'unavailable')
            ->assertJsonPath('tracking.location', null);

        // Unauthorized rider cannot submit GPS for this delivery
        $this->actingAs($otherRider->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7827,
                'longitude' => 4.5418,
            ])
            ->assertForbidden();

        // Assigned rider submits live GPS -> reports 'live' with coordinates
        $this->actingAs($rider->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7827000,
                'longitude' => 4.5418000,
                'accuracy_meters' => 12.5,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->getJson("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.gps_state', 'live')
            ->assertJsonPath('tracking.location.latitude', 7.7827)
            ->assertJsonPath('tracking.location.longitude', 4.5418);

        // Make GPS ping stale (older than 90s threshold) -> honestly reports 'stale'
        RiderLocation::query()
            ->where('rider_assignment_id', $assignment->id)
            ->update(['recorded_at' => now()->subMinutes(5)]);

        $this->getJson("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.gps_state', 'stale')
            ->assertJsonPath('tracking.tracking_active', true);

        // Complete delivery -> tracking stops immediately and hides coordinates
        $service->transition($assignment, DeliveryAssignmentStatus::Delivered, $rider->user);

        $this->getJson("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.tracking_active', false)
            ->assertJsonPath('tracking.gps_state', 'stopped')
            ->assertJsonPath('tracking.location', null);

        // Subsequent GPS pings after delivery completion are rejected
        $this->actingAs($rider->user)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7900,
                'longitude' => 4.5500,
            ])
            ->assertStatus(422);
    }

    public function test_prune_old_rider_locations_command_removes_expired_breadcrumbs(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);

        $order = $this->createOrder($this->kitchen, $this->osogbo);
        $rider = $this->createRider($this->osogbo);
        $service = app(RiderAssignmentService::class);
        $assignment = $service->assign($order, $rider, $admin);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::Accepted, $rider->user);
        $assignment = $service->transition($assignment, DeliveryAssignmentStatus::PickedUp, $rider->user);

        $locationService = app(RiderLocationService::class);
        $old = $locationService->recordLocation($assignment, $rider, 7.78, 4.54, null, null, now()->subDays(45));
        $recent = $locationService->recordLocation($assignment, $rider, 7.79, 4.55, null, null, now()->subDays(2));

        $this->artisan('dispatch:prune-locations --days=30')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('rider_locations', ['id' => $old->id]);
        $this->assertDatabaseHas('rider_locations', ['id' => $recent->id]);
    }
}
