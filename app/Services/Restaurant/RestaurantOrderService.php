<?php

namespace App\Services\Restaurant;

use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Cart;
use App\Models\CustomerAddress;
use App\Models\DeliveryZone;
use App\Models\MenuItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Orders\CartService;
use App\Services\Payments\PaymentMethodResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RestaurantOrderService
{
    public function __construct(
        private readonly MenuAvailabilityService $availabilityService,
        private readonly PaymentMethodResolver $paymentMethodResolver,
        private readonly CartService $cartService,
    ) {}

    /**
     * Create a Lick & Bite Kitchen order atomically from a customer's cart.
     * Re-validates live DB prices, branch availability, delivery zone, and per-business payment rules.
     *
     * @param  array<string, mixed>  $data
     */
    public function createFromCart(
        Business $business,
        Branch $branch,
        Cart $cart,
        array $data,
        ?User $user = null,
    ): Order {
        $fulfillment = FulfillmentMethod::from((string) $data['fulfillment_method']);
        $paymentMethod = PaymentMethod::from((string) $data['payment_method']);

        if (! $this->paymentMethodResolver->isAllowed($business, $fulfillment, $paymentMethod)) {
            throw ValidationException::withMessages([
                'payment_method' => 'The selected payment method is not enabled for this business and fulfillment option.',
            ]);
        }

        $deliveryZone = null;
        $deliveryFee = 0.0;
        $addressSnapshot = null;

        if ($fulfillment === FulfillmentMethod::Delivery) {
            $deliveryZone = DeliveryZone::query()
                ->whereKey($data['delivery_zone_id'] ?? null)
                ->where('branch_id', $branch->id)
                ->where('is_active', true)
                ->first();

            if ($deliveryZone === null) {
                throw ValidationException::withMessages([
                    'delivery_zone_id' => "Please select an active delivery zone for {$branch->name}.",
                ]);
            }

            $deliveryFee = (float) $deliveryZone->delivery_fee;

            if (! empty($data['customer_address_id']) && $user !== null) {
                $saved = CustomerAddress::query()
                    ->whereKey($data['customer_address_id'])
                    ->where('user_id', $user->id)
                    ->first();

                if ($saved === null) {
                    throw ValidationException::withMessages([
                        'customer_address_id' => 'Selected saved address was not found.',
                    ]);
                }

                $addressSnapshot = [
                    'label' => $saved->label,
                    'recipient_name' => $saved->recipient_name,
                    'phone' => $saved->phone,
                    'address_line' => $saved->address_line,
                    'landmark' => $saved->landmark,
                    'city' => $saved->city,
                    'state' => $saved->state,
                ];
            } else {
                $addressSnapshot = [
                    'recipient_name' => (string) $data['customer_name'],
                    'phone' => (string) $data['customer_phone'],
                    'address_line' => (string) $data['delivery_address'],
                    'landmark' => $data['delivery_landmark'] ?? null,
                    'city' => $branch->city,
                    'state' => $branch->state,
                ];
            }
        }

        return DB::transaction(function () use (
            $business,
            $branch,
            $cart,
            $data,
            $user,
            $fulfillment,
            $paymentMethod,
            $deliveryZone,
            $deliveryFee,
            $addressSnapshot
        ): Order {
            $cart->load('items.itemable');

            if ($cart->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'cart' => 'Your cart is empty.',
                ]);
            }

            $subtotal = 0.0;
            $preparedItems = [];

            foreach ($cart->items as $cartItem) {
                $menuItem = $cartItem->itemable;
                if (! $menuItem instanceof MenuItem) {
                    throw ValidationException::withMessages([
                        'cart' => 'Cart contains an invalid item for Lick & Bite Kitchen.',
                    ]);
                }

                if (! $this->availabilityService->isAvailableAtBranch($menuItem, $branch)) {
                    throw ValidationException::withMessages([
                        'cart' => "{$menuItem->name} is currently unavailable at {$branch->name}.",
                    ]);
                }

                $unitPrice = (float) $menuItem->price;
                $lineTotal = round($unitPrice * $cartItem->quantity, 2);
                $subtotal += $lineTotal;

                $preparedItems[] = [
                    'itemable_type' => MenuItem::class,
                    'itemable_id' => $menuItem->id,
                    'item_name_snapshot' => $menuItem->name,
                    'variation_snapshot' => null,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'special_instructions' => $cartItem->notes,
                ];
            }

            $subtotal = round($subtotal, 2);
            $total = round($subtotal + $deliveryFee, 2);

            $paymentStatus = $paymentMethod === PaymentMethod::Paystack
                ? PaymentStatus::Pending
                : PaymentStatus::Unpaid;

            $order = Order::query()->create([
                'order_number' => 'LB-'.strtoupper(substr($branch->slug, 0, 3)).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(4)),
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'user_id' => $user?->id,
                'guest_tracking_token' => bin2hex(random_bytes(32)),
                'customer_name' => (string) $data['customer_name'],
                'customer_email' => (string) $data['customer_email'],
                'customer_phone' => (string) $data['customer_phone'],
                'fulfillment_method' => $fulfillment,
                'delivery_zone_id' => $deliveryZone?->id,
                'delivery_address_snapshot' => $addressSnapshot,
                'delivery_instructions' => $data['delivery_instructions'] ?? null,
                'status' => OrderStatus::Pending,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'subtotal' => $subtotal,
                'delivery_fee' => $deliveryFee,
                'total' => $total,
                'placed_at' => now(),
            ]);

            foreach ($preparedItems as $itemData) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    ...$itemData,
                ]);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $order->id,
                'from_status' => null,
                'to_status' => OrderStatus::Pending,
                'changed_by_user_id' => $user?->id,
                'notes' => 'Order placed.',
                'created_at' => now(),
            ]);

            $this->cartService->clear($cart);

            return $order->fresh(['items', 'branch', 'deliveryZone', 'statusHistories']) ?? $order;
        });
    }
}
