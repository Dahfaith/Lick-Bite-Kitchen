<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\FulfillmentMethod;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryReservationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Filament\Resources\BranchInventories\BranchInventoryResource;
use App\Filament\Resources\JerseyOrders\JerseyOrderResource;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\InventoryReservation;
use App\Models\JerseyCategory;
use App\Models\JerseyProduct;
use App\Models\JerseyVariation;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderRequiresAttentionNotification;
use App\Notifications\PendingOrderEscalationNotification;
use App\Services\Jersey\InventoryService;
use App\Services\Jersey\JerseyOrderService;
use App\Services\Orders\CartService;
use App\Services\Payments\PaystackService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase5JerseyModuleTest extends TestCase
{
    use RefreshDatabase;

    private Business $jersey;

    private Branch $osogbo;

    private Branch $ilesha;

    private JerseyProduct $product;

    private JerseyVariation $variationL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->jersey = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $this->osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $this->ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();

        $category = JerseyCategory::factory()->create(['business_id' => $this->jersey->id]);
        $this->product = JerseyProduct::factory()->create([
            'category_id' => $category->id,
            'name' => 'Super Eagles Home Jersey',
            'base_price' => 25000.00,
        ]);
        $this->variationL = JerseyVariation::factory()->create([
            'jersey_product_id' => $this->product->id,
            'sku' => 'PT-SE-HOME-L',
            'size' => 'L',
            'edition' => 'Player Issue',
            'price_override' => 28000.00,
        ]);
    }

    public function test_branch_inventory_isolation_variation_pricing_and_postgresql_check_constraint(): void
    {
        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $ileshaInv = BranchInventory::factory()->create([
            'branch_id' => $this->ilesha->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);

        $this->assertEquals(28000.00, $this->variationL->effectivePrice());
        $this->assertSame(5, $osogboInv->availableQuantity());
        $this->assertSame(2, $ileshaInv->availableQuantity());

        // PostgreSQL CHECK constraint rejects reserved_quantity > quantity
        $this->expectException(QueryException::class);
        $osogboInv->update(['reserved_quantity' => 6]);
    }

    public function test_concurrent_purchases_cannot_oversell_branch_stock(): void
    {
        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);

        $cartService = app(CartService::class);
        $orderService = app(JerseyOrderService::class);

        $buyer1 = User::factory()->create();
        $cart1 = $cartService->resolve($this->jersey, $this->osogbo, $buyer1, 'sess-1', true);
        $this->assertNotNull($cart1);
        $cartService->addJerseyVariation($cart1, $this->variationL, $this->osogbo, 2);

        $orderService->createFromCart($this->jersey, $this->osogbo, $cart1, [
            'fulfillment_method' => FulfillmentMethod::Pickup->value,
            'payment_method' => PaymentMethod::Paystack->value,
            'customer_name' => 'Buyer One',
            'customer_email' => 'buyer1@example.com',
            'customer_phone' => '08030001111',
        ], $buyer1);

        $this->assertSame(2, $osogboInv->fresh()->reserved_quantity);
        $this->assertSame(0, $osogboInv->fresh()->availableQuantity());

        // Second buyer trying to reserve 1 unit at Osogbo is rejected cleanly
        $buyer2 = User::factory()->create();
        $cart2 = $cartService->resolve($this->jersey, $this->osogbo, $buyer2, 'sess-2', true);
        $this->assertNotNull($cart2);

        $this->expectException(ValidationException::class);
        $cartService->addJerseyVariation($cart2, $this->variationL, $this->osogbo, 1);
    }

    public function test_online_paystack_15_minute_hold_webhook_settlement_and_idempotency(): void
    {
        config()->set('services.paystack.secret_key', 'sk_test_jersey_secret');
        config()->set('services.paystack.base_url', 'https://api.paystack.co');

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/jersey1'],
            ], 200),
        ]);

        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 4,
            'reserved_quantity' => 0,
        ]);

        $cartService = app(CartService::class);
        $orderService = app(JerseyOrderService::class);
        $paystack = app(PaystackService::class);

        $cart = $cartService->resolve($this->jersey, $this->osogbo, null, 'guest-1', true);
        $this->assertNotNull($cart);
        $cartService->addJerseyVariation($cart, $this->variationL, $this->osogbo, 2);

        $order = $orderService->createFromCart($this->jersey, $this->osogbo, $cart, [
            'fulfillment_method' => FulfillmentMethod::Pickup->value,
            'payment_method' => PaymentMethod::Paystack->value,
            'customer_name' => 'Jersey Buyer',
            'customer_email' => 'buyer@example.com',
            'customer_phone' => '08030002222',
        ]);

        // Stock reserved (quantity untouched, reserved_quantity = 2)
        $this->assertSame(4, $osogboInv->fresh()->quantity);
        $this->assertSame(2, $osogboInv->fresh()->reserved_quantity);
        $reservation = $order->inventoryReservations()->firstOrFail();
        $this->assertSame(InventoryReservationType::OnlineCheckout, $reservation->reservation_type);
        $this->assertSame(InventoryReservationStatus::Active, $reservation->status);

        $init = $paystack->initialize($order, 'http://jerseys.lickandbite.test/payments/paystack/callback/'.$order->guest_tracking_token);
        $payment = $init['payment'];

        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'id' => 555001,
                'reference' => $payment->reference,
                'status' => 'success',
                'amount' => 5600000, // 2 x ₦28,000 in kobo
                'currency' => 'NGN',
            ],
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha512', $payload, 'sk_test_jersey_secret');
        $mainDomain = config('platform.main_domain');

        // Verified webhook settles payment to `paid`, permanently deducts stock, and converts reservation
        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
        ], $payload)->assertOk();

        $this->assertSame(PaymentStatus::Paid, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order->fresh()->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);
        $this->assertSame(2, $osogboInv->fresh()->quantity);
        $this->assertSame(0, $osogboInv->fresh()->reserved_quantity);
        $this->assertSame(InventoryReservationStatus::Converted, $reservation->fresh()->status);

        // Duplicate webhook is strictly idempotent (never double-deducts stock)
        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
        ], $payload)->assertOk();

        $this->assertSame(2, $osogboInv->fresh()->quantity);
        $this->assertSame(0, $osogboInv->fresh()->reserved_quantity);
    }

    public function test_15_minute_expiry_releases_stock_and_late_payment_triggers_requires_attention_and_resolution(): void
    {
        Notification::fake();
        config()->set('services.paystack.secret_key', 'sk_test_late_secret');
        config()->set('services.paystack.base_url', 'https://api.paystack.co');

        Http::fake([
            'https://api.paystack.co/transaction/initialize' => Http::response([
                'status' => true,
                'data' => ['authorization_url' => 'https://checkout.paystack.com/late1'],
            ], 200),
        ]);

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::SuperAdmin->value);

        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 1,
            'reserved_quantity' => 0,
        ]);
        $ileshaInv = BranchInventory::factory()->create([
            'branch_id' => $this->ilesha->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 2,
            'reserved_quantity' => 0,
        ]);

        $cartService = app(CartService::class);
        $orderService = app(JerseyOrderService::class);
        $inventoryService = app(InventoryService::class);
        $paystack = app(PaystackService::class);

        // Buyer 1 starts Paystack checkout for the last jersey at Osogbo
        $cart1 = $cartService->resolve($this->jersey, $this->osogbo, null, 'late-1', true);
        $this->assertNotNull($cart1);
        $cartService->addJerseyVariation($cart1, $this->variationL, $this->osogbo, 1);
        $order1 = $orderService->createFromCart($this->jersey, $this->osogbo, $cart1, [
            'fulfillment_method' => FulfillmentMethod::Pickup->value,
            'payment_method' => PaymentMethod::Paystack->value,
            'customer_name' => 'Late Buyer',
            'customer_email' => 'late@example.com',
            'customer_phone' => '08030003333',
        ]);
        $init = $paystack->initialize($order1, 'http://jerseys.lickandbite.test/cb');
        $payment1 = $init['payment'];

        // Simulate 16 minutes passing -> scheduler expires hold and releases stock
        InventoryReservation::query()->where('order_id', $order1->id)->update([
            'expires_at' => now()->subMinute(),
        ]);
        Artisan::call('inventory:release-expired');

        $this->assertSame(0, $osogboInv->fresh()->reserved_quantity);
        $this->assertSame(1, $osogboInv->fresh()->availableQuantity());
        $this->assertSame(OrderStatus::Cancelled, $order1->fresh()->status);

        // Buyer 2 buys that last jersey at Osogbo (stock now 0!)
        $osogboInv->update(['quantity' => 0]);

        // Now Late Buyer's Paystack webhook arrives confirming payment succeeded!
        $payload = json_encode([
            'event' => 'charge.success',
            'data' => [
                'id' => 999888,
                'reference' => $payment1->reference,
                'status' => 'success',
                'amount' => 2800000,
                'currency' => 'NGN',
            ],
        ], JSON_THROW_ON_ERROR);
        $sig = hash_hmac('sha512', $payload, 'sk_test_late_secret');
        $mainDomain = config('platform.main_domain');

        $this->call('POST', "http://{$mainDomain}/webhooks/paystack", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_PAYSTACK_SIGNATURE' => $sig,
        ], $payload)->assertOk();

        // Payment MUST stay `paid`, order MUST be `requires_attention`, stock stays 0 (never negative), admin notified!
        $this->assertSame(PaymentStatus::Paid, $payment1->fresh()->status);
        $this->assertSame(PaymentStatus::Paid, $order1->fresh()->payment_status);
        $this->assertSame(OrderStatus::RequiresAttention, $order1->fresh()->status);
        $this->assertSame(0, $osogboInv->fresh()->quantity);
        Notification::assertSentTo($owner, OrderRequiresAttentionNotification::class);

        // Admin transfers 1 unit from Ilesha to Osogbo and resolves `requires_attention` -> `confirmed`!
        $inventoryService->transferStock($this->ilesha, $this->osogbo, $this->variationL, 1, $owner, 'Cover late paid order');
        $this->assertSame(1, $ileshaInv->fresh()->quantity);
        $this->assertSame(1, $osogboInv->fresh()->quantity);

        $resolved = $inventoryService->resolveRequiresAttentionByConfirming($order1->fresh(), $owner);
        $this->assertSame(OrderStatus::Confirmed, $resolved->status);
        $this->assertSame(0, $osogboInv->fresh()->quantity);
    }

    public function test_offline_order_reserves_immediately_deducts_on_staff_confirm_and_enforces_configurable_deadline(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::SuperAdmin->value);

        $this->jersey->update([
            'allow_pay_on_pickup' => true,
            'offline_confirmation_deadline_hours' => 12,
        ]);

        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 5,
            'reserved_quantity' => 0,
        ]);

        $cartService = app(CartService::class);
        $orderService = app(JerseyOrderService::class);

        // Order 1: Pay on Pickup -> reserves 2 units immediately, physical quantity remains 5
        $cart1 = $cartService->resolve($this->jersey, $this->osogbo, null, 'off-1', true);
        $this->assertNotNull($cart1);
        $cartService->addJerseyVariation($cart1, $this->variationL, $this->osogbo, 2);

        $order1 = $orderService->createFromCart($this->jersey, $this->osogbo, $cart1, [
            'fulfillment_method' => FulfillmentMethod::Pickup->value,
            'payment_method' => PaymentMethod::PayOnPickup->value,
            'customer_name' => 'Offline Buyer 1',
            'customer_email' => 'off1@example.com',
            'customer_phone' => '08030004444',
        ]);

        $this->assertSame(5, $osogboInv->fresh()->quantity);
        $this->assertSame(2, $osogboInv->fresh()->reserved_quantity);
        $res1 = $order1->inventoryReservations()->firstOrFail();
        $this->assertSame(InventoryReservationType::OfflineConfirmation, $res1->reservation_type);

        // Staff confirms -> permanently deducts 2 units
        $orderService->confirmOfflineOrder($order1, $owner);
        $this->assertSame(3, $osogboInv->fresh()->quantity);
        $this->assertSame(0, $osogboInv->fresh()->reserved_quantity);
        $this->assertSame(OrderStatus::Confirmed, $order1->fresh()->status);

        // Order 2: Pay on Pickup -> approaches deadline (escalated), then exceeds deadline (auto-released)
        $cart2 = $cartService->resolve($this->jersey, $this->osogbo, null, 'off-2', true);
        $this->assertNotNull($cart2);
        $cartService->addJerseyVariation($cart2, $this->variationL, $this->osogbo, 1);
        $order2 = $orderService->createFromCart($this->jersey, $this->osogbo, $cart2, [
            'fulfillment_method' => FulfillmentMethod::Pickup->value,
            'payment_method' => PaymentMethod::PayOnPickup->value,
            'customer_name' => 'Offline Buyer 2',
            'customer_email' => 'off2@example.com',
            'customer_phone' => '08030005555',
        ]);

        // Simulate 80% of 12h deadline elapsed -> escalation alert sent
        InventoryReservation::query()->where('order_id', $order2->id)->update([
            'created_at' => now()->subHours(10),
            'expires_at' => now()->addHours(2),
        ]);
        Artisan::call('inventory:release-expired');
        Notification::assertSentTo($owner, PendingOrderEscalationNotification::class);
        $this->assertSame(1, $osogboInv->fresh()->reserved_quantity);

        // Simulate deadline passed -> hold auto-released and order cancelled
        InventoryReservation::query()->where('order_id', $order2->id)->update([
            'expires_at' => now()->subMinute(),
        ]);
        Artisan::call('inventory:release-expired');
        $this->assertSame(0, $osogboInv->fresh()->reserved_quantity);
        $this->assertSame(OrderStatus::Cancelled, $order2->fresh()->status);
    }

    public function test_business_branch_and_customer_isolation_for_pitch_and_thread(): void
    {
        $osogboInv = BranchInventory::factory()->create([
            'branch_id' => $this->osogbo->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 5,
        ]);
        $ileshaInv = BranchInventory::factory()->create([
            'branch_id' => $this->ilesha->id,
            'jersey_variation_id' => $this->variationL->id,
            'quantity' => 3,
        ]);

        $restaurantManager = User::factory()->create();
        $restaurantManager->assignRole(UserRole::RestaurantManager->value);

        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $this->osogbo->id,
            'business_id' => null,
        ]);

        // Restaurant Manager cannot view or edit jersey inventory or products
        $this->assertFalse(Gate::forUser($restaurantManager)->allows('view', $osogboInv));
        $this->assertFalse(Gate::forUser($restaurantManager)->allows('view', $this->product));

        // Osogbo Branch Manager sees ONLY Osogbo inventory in Filament
        Auth::login($osogboManager);
        $this->assertSame([$osogboInv->id], BranchInventoryResource::getEloquentQuery()->pluck('id')->all());
        $this->assertEmpty(JerseyOrderResource::getEloquentQuery()->where('branch_id', $this->ilesha->id)->get());

        // Customer order privacy on jerseys.lickandbite.test
        $jerseyDomain = config('platform.jersey_domain');
        $customerA = User::factory()->create();
        $customerB = User::factory()->create();

        $orderA = Order::query()->create([
            'order_number' => 'PT-OSG-PRIV-001',
            'business_id' => $this->jersey->id,
            'branch_id' => $this->osogbo->id,
            'user_id' => $customerA->id,
            'guest_tracking_token' => bin2hex(random_bytes(32)),
            'customer_name' => $customerA->name,
            'customer_email' => $customerA->email,
            'customer_phone' => '08030006666',
            'fulfillment_method' => FulfillmentMethod::Pickup,
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::PayOnPickup,
            'payment_status' => PaymentStatus::Unpaid,
            'subtotal' => 28000.00,
            'delivery_fee' => 0,
            'total' => 28000.00,
            'placed_at' => now(),
        ]);

        $this->actingAs($customerA)->get("http://{$jerseyDomain}/orders/{$orderA->id}")->assertOk();
        $this->actingAs($customerB)->get("http://{$jerseyDomain}/orders/{$orderA->id}")->assertForbidden();
        $this->get("http://{$jerseyDomain}/shop")->assertOk();
        $this->get("http://{$jerseyDomain}/products/{$this->product->slug}")->assertOk();
    }
}
