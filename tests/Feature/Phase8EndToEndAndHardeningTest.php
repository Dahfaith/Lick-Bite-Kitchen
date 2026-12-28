<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\DeliveryAssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Business;
use App\Models\BusinessBranch;
use App\Models\DeliveryZone;
use App\Models\JerseyCategory;
use App\Models\JerseyProduct;
use App\Models\JerseyVariation;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\RestaurantCategory;
use App\Models\Rider;
use App\Models\User;
use App\Notifications\DeliveryEventNotification;
use App\Notifications\OrderRequiresAttentionNotification;
use App\Services\Delivery\RiderAssignmentService;
use Database\Seeders\BusinessAndBranchSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class Phase8EndToEndAndHardeningTest extends TestCase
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

        config()->set('services.paystack.secret_key', 'sk_test_phase8_verification_key');
        config()->set('services.paystack.public_key', 'pk_test_phase8_verification_key');
    }

    public function test_full_end_to_end_kitchen_journey_from_menu_to_delivered_and_reservation(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');

        // Configure restaurant category, item, zone, and Osogbo operating hours for reservations
        $category = RestaurantCategory::query()->create([
            'business_id' => $this->kitchen->id,
            'name' => 'Rice Dishes',
            'slug' => 'rice-dishes',
            'is_active' => true,
        ]);
        $item = MenuItem::query()->create([
            'category_id' => $category->id,
            'name' => 'Smoky Jollof & Grilled Chicken',
            'slug' => 'smoky-jollof-chicken',
            'price' => '6500.00',
            'is_available' => true,
        ]);
        $zone = DeliveryZone::query()->create([
            'branch_id' => $this->osogbo->id,
            'name' => 'Osogbo Central',
            'delivery_fee' => '1200.00',
            'estimated_minutes' => 30,
            'is_active' => true,
        ]);

        // Configure branch hours & reservation capacity
        $dayName = strtolower(now()->addDay()->englishDayOfWeek);
        $this->osogbo->update([
            'operating_hours' => [$dayName => ['open' => '09:00', 'close' => '21:00']],
        ]);
        BusinessBranch::query()
            ->where('business_id', $this->kitchen->id)
            ->where('branch_id', $this->osogbo->id)
            ->update([
                'reservation_capacity' => 20,
                'reservation_slot_minutes' => 60,
            ]);

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/e2e-kitchen-test',
                    'reference' => 'PSK-E2E-KITCHEN',
                ],
            ]),
        ]);

        // 1. Authenticated customer browses menu, adds to cart, and checks out via Paystack
        $customer = User::factory()->create(['is_active' => true]);
        $customer->assignRole(UserRole::Customer->value);

        $this->actingAs($customer)
            ->get("http://{$mainDomain}/menu?branch={$this->osogbo->id}")
            ->assertOk();

        $this->actingAs($customer)
            ->post("http://{$mainDomain}/cart/items", [
                'branch_id' => $this->osogbo->id,
                'menu_item_id' => $item->id,
                'quantity' => 2,
            ])
            ->assertRedirect();

        $this->actingAs($customer)
            ->post("http://{$mainDomain}/checkout", [
                'branch_id' => $this->osogbo->id,
                'fulfillment_method' => 'delivery',
                'payment_method' => PaymentMethod::Paystack->value,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_phone' => '08011112222',
                'delivery_zone_id' => $zone->id,
                'delivery_address' => '14 Gbongan Road',
                'landmark' => 'Opposite Oja Oba',
            ])
            ->assertRedirect('https://checkout.paystack.com/e2e-kitchen-test');

        $order = Order::query()->where('user_id', $customer->id)->latest('id')->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        // 2. Signed Paystack webhook confirms payment
        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => (int) round(((float) $order->total) * 100),
                'currency' => 'NGN',
            ],
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha512', $payload, (string) config('services.paystack.secret_key'));

        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
        ], $payload)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);

        // 3. Shared dispatch assigns rider, rider updates lifecycle + GPS, completes delivery
        $admin = User::factory()->create();
        $admin->assignRole(UserRole::SuperAdmin->value);
        $riderUser = User::factory()->create(['is_active' => true]);
        $riderUser->assignRole(UserRole::DispatchRider->value);
        $rider = Rider::query()->create([
            'user_id' => $riderUser->id,
            'branch_id' => $this->osogbo->id,
            'vehicle_type' => 'Motorcycle',
            'phone' => '08099998888',
            'is_active' => true,
            'is_available' => true,
        ]);

        $dispatch = app(RiderAssignmentService::class);
        $assignment = $dispatch->assign($order->fresh(), $rider, $admin);
        $assignment = $dispatch->transition($assignment, DeliveryAssignmentStatus::Accepted, $riderUser);
        $assignment = $dispatch->transition($assignment, DeliveryAssignmentStatus::PickedUp, $riderUser);
        $assignment = $dispatch->transition($assignment, DeliveryAssignmentStatus::InTransit, $riderUser);

        $this->actingAs($riderUser)
            ->postJson("http://{$mainDomain}/rider/deliveries/{$assignment->id}/location", [
                'latitude' => 7.7712,
                'longitude' => 4.5567,
            ])
            ->assertOk();

        $this->actingAs($customer)
            ->getJson("http://{$mainDomain}/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.gps_state', 'live');

        $dispatch->transition($assignment, DeliveryAssignmentStatus::Delivered, $riderUser);

        $this->assertSame(OrderStatus::Delivered, $order->fresh()->status);
        $this->actingAs($customer)
            ->getJson("http://{$mainDomain}/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('tracking.gps_state', 'stopped')
            ->assertJsonPath('tracking.location', null);

        // Verify notifications were dispatched and mail message renders cleanly
        Notification::assertSentTo($customer, DeliveryEventNotification::class, function (DeliveryEventNotification $n) use ($customer): bool {
            $mail = $n->toMail($customer);

            return str_contains((string) $mail->subject, 'Lick & Bite Kitchen');
        });

        // 4. Customer books a dine-in reservation
        $this->actingAs($customer)
            ->post("http://{$mainDomain}/reserve", [
                'branch_id' => $this->osogbo->id,
                'customer_name' => $customer->name,
                'customer_email' => $customer->email,
                'customer_phone' => '08011112222',
                'reservation_date' => now()->addDay()->toDateString(),
                'reservation_time' => '18:00',
                'guest_count' => 4,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('reservations', [
            'branch_id' => $this->osogbo->id,
            'customer_email' => $customer->email,
            'guest_count' => 4,
        ]);
    }

    public function test_full_end_to_end_jersey_journey_paystack_idempotency_and_late_payment_attention(): void
    {
        Notification::fake();

        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(UserRole::SuperAdmin->value);

        $cat = JerseyCategory::query()->create([
            'business_id' => $this->jersey->id,
            'name' => 'National Teams',
            'slug' => 'national-teams',
            'is_active' => true,
        ]);
        $product = JerseyProduct::query()->create([
            'category_id' => $cat->id,
            'name' => 'Super Eagles Home 2026',
            'slug' => 'super-eagles-home-2026',
            'base_price' => '28000.00',
            'is_active' => true,
        ]);
        $variation = JerseyVariation::query()->create([
            'jersey_product_id' => $product->id,
            'sku' => 'NGA-2026-L',
            'size' => 'L',
            'is_active' => true,
        ]);
        $inventory = BranchInventory::query()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $variation->id,
            'quantity' => 1,
            'reserved_quantity' => 0,
            'low_stock_threshold' => 2,
        ]);

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => [
                    'authorization_url' => 'https://checkout.paystack.com/e2e-jersey-test',
                    'reference' => 'PSK-E2E-JERSEY',
                ],
            ]),
        ]);

        // 1. Guest browses jersey storefront, adds final unit, checks out via Paystack
        $this->get("http://{$jerseyDomain}/shop?branch={$this->osogbo->id}")->assertOk();
        $this->get("http://{$jerseyDomain}/products/{$product->slug}?branch={$this->osogbo->id}")->assertOk();

        $this->post("http://{$jerseyDomain}/cart/items", [
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $variation->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post("http://{$jerseyDomain}/checkout", [
            'branch_id' => $this->osogbo->id,
            'fulfillment_method' => 'pickup',
            'payment_method' => PaymentMethod::Paystack->value,
            'customer_name' => 'Guest Fan',
            'customer_email' => 'fan@example.com',
            'customer_phone' => '08055556666',
        ])->assertRedirect('https://checkout.paystack.com/e2e-jersey-test');

        $order = Order::query()->where('customer_email', 'fan@example.com')->latest('id')->firstOrFail();
        $payment = Payment::query()->where('order_id', $order->id)->firstOrFail();

        // Stock is reserved (1 of 1)
        $this->assertSame(1, $inventory->fresh()->reserved_quantity);

        // 2. Invalid webhook signature is rejected
        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => (int) round(((float) $order->total) * 100),
                'currency' => 'NGN',
            ],
        ], JSON_THROW_ON_ERROR);

        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => 'invalid-hmac-signature',
        ], $payload)->assertStatus(401);

        // 3. Simulate 15-minute reservation expiry AND another buyer taking the final unit
        $order->inventoryReservations()->update(['expires_at' => now()->subMinutes(20)]);
        $this->artisan('inventory:release-expired')->assertExitCode(0);
        $this->assertSame(0, $inventory->fresh()->reserved_quantity);

        // Stock sold out to someone else before late webhook arrives
        $inventory->update(['quantity' => 0]);

        // 4. Late valid Paystack webhook arrives -> payment stays PAID, order moves to requires_attention, admin alerted!
        $validSig = hash_hmac('sha512', $payload, (string) config('services.paystack.secret_key'));
        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $validSig,
        ], $payload)->assertOk();

        // Duplicate webhook delivery must be idempotent
        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $validSig,
        ], $payload)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::RequiresAttention, $order->fresh()->status);
        $this->assertSame(0, $inventory->fresh()->quantity); // Never negative!
        Notification::assertSentToTimes($admin, OrderRequiresAttentionNotification::class, 1);
    }

    public function test_security_headers_and_health_endpoint_are_active(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        foreach (["http://{$mainDomain}/", "http://{$jerseyDomain}/"] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Permissions-Policy', 'geolocation=(self), camera=(), microphone=()');
        }

        $this->get("http://{$mainDomain}/up")->assertOk();
    }
}
