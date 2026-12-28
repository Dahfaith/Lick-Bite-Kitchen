<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Models\Branch;
use App\Models\BranchMenuItemOverride;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\BusinessBranch;
use App\Models\CustomerAddress;
use App\Models\DeliveryZone;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantCategory;
use App\Models\User;
use App\Services\Orders\OrderStatusService;
use App\Services\Payments\PaystackService;
use App\Services\Restaurant\MenuAvailabilityService;
use App\Services\Restaurant\ReservationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase4KitchenModuleTest extends TestCase
{
    use RefreshDatabase;

    private Business $kitchen;

    private Branch $osogbo;

    private Branch $ilesha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $this->osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $this->ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();
    }

    public function test_shared_menu_pricing_and_branch_availability_overrides(): void
    {
        $category = RestaurantCategory::factory()->create(['business_id' => $this->kitchen->id]);
        $jollof = MenuItem::factory()->create([
            'category_id' => $category->id,
            'name' => 'Smoky Jollof Rice',
            'price' => 3500.00,
            'is_available' => true,
        ]);

        $availability = app(MenuAvailabilityService::class);
        $this->assertTrue($availability->isAvailableAtBranch($jollof, $this->osogbo));
        $this->assertTrue($availability->isAvailableAtBranch($jollof, $this->ilesha));

        // Temporary Osogbo-only unavailability override
        $override = BranchMenuItemOverride::query()->create([
            'branch_id' => $this->osogbo->id,
            'menu_item_id' => $jollof->id,
            'is_available' => false,
            'reason' => 'Sold out at Osogbo',
            'expires_at' => now()->addHours(4),
        ]);

        $this->assertFalse($availability->isAvailableAtBranch($jollof, $this->osogbo));
        $this->assertTrue($availability->isAvailableAtBranch($jollof, $this->ilesha));

        // Expired override restores availability at Osogbo
        $override->update(['expires_at' => now()->subMinute()]);
        $this->assertTrue($availability->isAvailableAtBranch($jollof, $this->osogbo));

        // Global unavailability disables at both branches
        $jollof->update(['is_available' => false]);
        $this->assertFalse($availability->isAvailableAtBranch($jollof, $this->osogbo));
        $this->assertFalse($availability->isAvailableAtBranch($jollof, $this->ilesha));
    }

    public function test_guest_checkout_creates_immutable_order_snapshots_and_tracking_token(): void
    {
        $mainDomain = config('platform.main_domain');
        $category = RestaurantCategory::factory()->create(['business_id' => $this->kitchen->id]);
        $item = MenuItem::factory()->create([
            'category_id' => $category->id,
            'name' => 'Ofada Rice Special',
            'price' => 4500.00,
            'is_available' => true,
        ]);

        $zone = DeliveryZone::factory()->create([
            'branch_id' => $this->osogbo->id,
            'name' => 'Central Osogbo',
            'delivery_fee' => 1500.00,
            'is_active' => true,
        ]);

        // Add to cart
        $this->post("http://{$mainDomain}/cart/items", [
            'branch_id' => $this->osogbo->id,
            'menu_item_id' => $item->id,
            'quantity' => 2,
        ])->assertRedirect();

        // Checkout as guest with Pay on Delivery
        $response = $this->post("http://{$mainDomain}/checkout", [
            'branch_id' => $this->osogbo->id,
            'fulfillment_method' => FulfillmentMethod::Delivery->value,
            'payment_method' => PaymentMethod::PayOnDelivery->value,
            'customer_name' => 'Tunde Bakare',
            'customer_email' => 'tunde@example.com',
            'customer_phone' => '08030001111',
            'delivery_zone_id' => $zone->id,
            'delivery_address' => '12 Alekuwodo Road',
            'delivery_landmark' => 'Opposite Market',
        ]);

        $order = Order::query()->firstOrFail();
        $response->assertRedirect(route('kitchen.orders.track', ['token' => $order->guest_tracking_token]));

        $this->assertSame($this->kitchen->id, $order->business_id);
        $this->assertSame($this->osogbo->id, $order->branch_id);
        $this->assertEquals(9000.00, (float) $order->subtotal);
        $this->assertEquals(1500.00, (float) $order->delivery_fee);
        $this->assertEquals(10500.00, (float) $order->total);
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);
        $this->assertSame(OrderStatus::Pending, $order->status);

        // Mutating menu price afterwards must NEVER change historical order snapshot
        $item->update(['name' => 'Renamed Dish', 'price' => 9999.00]);
        $orderItem = $order->items()->firstOrFail();
        $this->assertSame('Ofada Rice Special', $orderItem->item_name_snapshot);
        $this->assertEquals(4500.00, (float) $orderItem->unit_price);

        // Guest tracking page works via token
        $this->get("http://{$mainDomain}/orders/track/{$order->guest_tracking_token}")->assertOk();
    }

    public function test_checkout_rejects_disabled_payment_methods_and_cross_branch_delivery_zones(): void
    {
        $mainDomain = config('platform.main_domain');
        $category = RestaurantCategory::factory()->create(['business_id' => $this->kitchen->id]);
        $item = MenuItem::factory()->create(['category_id' => $category->id, 'price' => 3000.00]);
        $ileshaZone = DeliveryZone::factory()->create(['branch_id' => $this->ilesha->id, 'delivery_fee' => 1000.00]);

        $this->post("http://{$mainDomain}/cart/items", [
            'branch_id' => $this->osogbo->id,
            'menu_item_id' => $item->id,
            'quantity' => 1,
        ]);

        // Cross-branch zone rejected
        $this->post("http://{$mainDomain}/checkout", [
            'branch_id' => $this->osogbo->id,
            'fulfillment_method' => FulfillmentMethod::Delivery->value,
            'payment_method' => PaymentMethod::PayOnDelivery->value,
            'customer_name' => 'Guest',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '08030002222',
            'delivery_zone_id' => $ileshaZone->id,
            'delivery_address' => '10 Main St',
        ])->assertSessionHasErrors('delivery_zone_id');

        // Disabling Pay on Delivery for Lick & Bite blocks checkout with Pay on Delivery
        $this->kitchen->update(['allow_pay_on_delivery' => false]);
        $osogboZone = DeliveryZone::factory()->create(['branch_id' => $this->osogbo->id, 'delivery_fee' => 1000.00]);

        $this->post("http://{$mainDomain}/checkout", [
            'branch_id' => $this->osogbo->id,
            'fulfillment_method' => FulfillmentMethod::Delivery->value,
            'payment_method' => PaymentMethod::PayOnDelivery->value,
            'customer_name' => 'Guest',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '08030002222',
            'delivery_zone_id' => $osogboZone->id,
            'delivery_address' => '10 Main St',
        ])->assertSessionHasErrors('payment_method');
    }

    public function test_authenticated_checkout_with_saved_address_and_customer_order_privacy(): void
    {
        $mainDomain = config('platform.main_domain');
        $customerA = User::factory()->create();
        $customerB = User::factory()->create();

        $address = CustomerAddress::factory()->default()->forBranch($this->osogbo)->create([
            'user_id' => $customerA->id,
        ]);
        $zone = DeliveryZone::factory()->create(['branch_id' => $this->osogbo->id, 'delivery_fee' => 1200.00]);
        $category = RestaurantCategory::factory()->create(['business_id' => $this->kitchen->id]);
        $item = MenuItem::factory()->create(['category_id' => $category->id, 'price' => 2500.00]);

        $this->actingAs($customerA)->post("http://{$mainDomain}/cart/items", [
            'branch_id' => $this->osogbo->id,
            'menu_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $this->actingAs($customerA)->post("http://{$mainDomain}/checkout", [
            'branch_id' => $this->osogbo->id,
            'fulfillment_method' => FulfillmentMethod::Delivery->value,
            'payment_method' => PaymentMethod::PayOnDelivery->value,
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => $address->phone,
            'delivery_zone_id' => $zone->id,
            'customer_address_id' => $address->id,
        ])->assertRedirect();

        $order = Order::query()->firstOrFail();

        $this->actingAs($customerA)->get("http://{$mainDomain}/orders/{$order->id}")->assertOk();
        $this->actingAs($customerB)->get("http://{$mainDomain}/orders/{$order->id}")->assertForbidden();
    }

    public function test_reservations_require_branch_config_prevent_overbooking_and_support_walk_ins(): void
    {
        $mainDomain = config('platform.main_domain');
        $service = app(ReservationService::class);
        $nextMonday = now()->next('Monday')->toDateString();

        // Unconfigured branch returns configured: false and rejects booking
        $this->getJson("http://{$mainDomain}/reserve/slots?branch_id={$this->osogbo->id}&date={$nextMonday}")
            ->assertOk()
            ->assertJson(['configured' => false]);

        $this->post("http://{$mainDomain}/reserve", [
            'branch_id' => $this->osogbo->id,
            'customer_name' => 'Kemi Ade',
            'customer_phone' => '08031112222',
            'reservation_date' => $nextMonday,
            'reservation_time' => '12:00',
            'guest_count' => 2,
        ])->assertSessionHasErrors('branch_id');

        // Configure Osogbo branch operating hours, 30-min slots, and capacity of 6 guests
        $this->osogbo->update([
            'operating_hours' => [
                'monday' => ['open' => '10:00', 'close' => '20:00'],
            ],
        ]);
        BusinessBranch::query()
            ->where('business_id', $this->kitchen->id)
            ->where('branch_id', $this->osogbo->id)
            ->update([
                'reservation_capacity' => 6,
                'reservation_slot_minutes' => 30,
            ]);

        // Valid booking for 4 guests succeeds
        $this->post("http://{$mainDomain}/reserve", [
            'branch_id' => $this->osogbo->id,
            'customer_name' => 'Kemi Ade',
            'customer_phone' => '08031112222',
            'reservation_date' => $nextMonday,
            'reservation_time' => '12:00',
            'guest_count' => 4,
        ])->assertSessionHasNoErrors();

        // Second booking for 3 guests at same slot exceeds capacity (4 + 3 > 6)
        $this->post("http://{$mainDomain}/reserve", [
            'branch_id' => $this->osogbo->id,
            'customer_name' => 'Sola Ojo',
            'customer_phone' => '08039998888',
            'reservation_date' => $nextMonday,
            'reservation_time' => '12:00',
            'guest_count' => 3,
        ])->assertSessionHasErrors('guest_count');

        // Walk-in booking for remaining 2 seats succeeds and seats immediately
        $staff = User::factory()->create();
        $walkIn = $service->create($this->osogbo->fresh(), [
            'customer_name' => 'Walk-In Guest',
            'customer_phone' => '08035556666',
            'reservation_date' => $nextMonday,
            'reservation_time' => '12:00',
            'guest_count' => 2,
        ], $staff, isWalkIn: true);

        $this->assertTrue($walkIn->is_walk_in);
        $this->assertSame(ReservationStatus::Seated, $walkIn->status);
    }

    public function test_order_status_transitions_and_branch_scoping_in_filament(): void
    {
        $statusService = app(OrderStatusService::class);
        $osogboOrder = Order::query()->create([
            'order_number' => 'LB-OSG-TEST-001',
            'business_id' => $this->kitchen->id,
            'branch_id' => $this->osogbo->id,
            'guest_tracking_token' => bin2hex(random_bytes(32)),
            'customer_name' => 'Test User',
            'customer_email' => 'test@example.com',
            'customer_phone' => '08030000001',
            'fulfillment_method' => FulfillmentMethod::Pickup,
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::PayOnPickup,
            'payment_status' => PaymentStatus::Unpaid,
            'subtotal' => 2000.00,
            'delivery_fee' => 0,
            'total' => 2000.00,
            'placed_at' => now(),
        ]);

        $ileshaOrder = Order::query()->create([
            'order_number' => 'LB-ILS-TEST-001',
            'business_id' => $this->kitchen->id,
            'branch_id' => $this->ilesha->id,
            'guest_tracking_token' => bin2hex(random_bytes(32)),
            'customer_name' => 'Ilesha User',
            'customer_email' => 'ilesha@example.com',
            'customer_phone' => '08030000002',
            'fulfillment_method' => FulfillmentMethod::Delivery,
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::PayOnDelivery,
            'payment_status' => PaymentStatus::Unpaid,
            'subtotal' => 3000.00,
            'delivery_fee' => 1000.00,
            'total' => 4000.00,
            'placed_at' => now(),
        ]);

        // Valid pickup progression
        $osogboOrder = $statusService->transition($osogboOrder, OrderStatus::Confirmed);
        $osogboOrder = $statusService->transition($osogboOrder, OrderStatus::Processing);
        $this->assertSame(OrderStatus::Processing, $osogboOrder->status);

        // Pickup order cannot transition to AssignedToRider
        try {
            $statusService->transition($osogboOrder, OrderStatus::AssignedToRider);
            $this->fail('Expected ValidationException for invalid pickup transition.');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        // Branch isolation in Filament OrderResource & ReservationResource
        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => null,
        ]);

        Auth::login($osogboManager);
        $this->assertSame([$osogboOrder->id], OrderResource::getEloquentQuery()->pluck('id')->all());
        $this->assertEmpty(ReservationResource::getEloquentQuery()->where('branch_id', $this->ilesha->id)->get());
    }

    public function test_paystack_server_init_webhook_signature_and_idempotent_settlement(): void
    {
        config()->set('services.paystack.secret_key', 'sk_test_phase4_secret');
        config()->set('services.paystack.base_url', 'https://api.paystack.co');

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'message' => 'Authorization URL created',
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/test123',
                    'access_code' => 'test123',
                    'reference' => 'PSK-TEST',
                ],
            ], 200),
        ]);

        $order = Order::query()->create([
            'order_number' => 'LB-OSG-PSK-001',
            'business_id' => $this->kitchen->id,
            'branch_id' => $this->osogbo->id,
            'guest_tracking_token' => bin2hex(random_bytes(32)),
            'customer_name' => 'Paystack Customer',
            'customer_email' => 'paystack@example.com',
            'customer_phone' => '08030009999',
            'fulfillment_method' => FulfillmentMethod::Pickup,
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::Paystack,
            'payment_status' => PaymentStatus::Pending,
            'subtotal' => 5000.00,
            'delivery_fee' => 0,
            'total' => 5000.00,
            'placed_at' => now(),
        ]);

        $paystack = app(PaystackService::class);
        $init = $paystack->initialize($order, 'http://lickandbite.test/payments/paystack/callback/'.$order->guest_tracking_token);

        $this->assertSame('https://checkout.paystack.com/test123', $init['authorization_url']);
        $payment = $init['payment'];
        $this->assertSame(PaymentStatus::Pending, $payment->status);

        $mainDomain = config('platform.main_domain');
        $webhookPayload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'id' => 987654321,
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => 500000, // ₦5,000.00 in kobo
                'currency' => 'NGN',
            ],
        ], JSON_THROW_ON_ERROR);

        // 1. Invalid signature rejected with 401
        $this->call(
            'POST',
            "http://{$mainDomain}/webhooks/paystack",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'invalid-sig'],
            $webhookPayload,
        )->assertUnauthorized();

        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        // 2. Valid HMAC-SHA512 signature settles to canonical PaymentStatus::Paid and confirms order
        $validSignature = hash_hmac('sha512', $webhookPayload, 'sk_test_phase4_secret');
        $this->call(
            'POST',
            "http://{$mainDomain}/webhooks/paystack",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $validSignature],
            $webhookPayload,
        )->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame(1, $order->statusHistories()->count());

        // 3. Duplicate webhook delivery is strictly idempotent (no duplicate history rows)
        $this->call(
            'POST',
            "http://{$mainDomain}/webhooks/paystack",
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => $validSignature],
            $webhookPayload,
        )->assertOk();

        $this->assertSame(1, $order->statusHistories()->count());
        $this->assertSame(PaymentStatus::Paid, Payment::query()->findOrFail($payment->id)->status);
    }
}
