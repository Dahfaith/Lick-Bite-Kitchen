<?php

namespace App\Services\Jersey;

use App\Enums\FulfillmentMethod;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryReservationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Branch;
use App\Models\Business;
use App\Models\Cart;
use App\Models\CustomerAddress;
use App\Models\DeliveryZone;
use App\Models\JerseyVariation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\Orders\CartService;
use App\Services\Orders\OrderStatusService;
use App\Services\Payments\PaymentMethodResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JerseyOrderService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly PaymentMethodResolver $paymentMethodResolver,
        private readonly CartService $cartService,
        private readonly OrderStatusService $orderStatusService,
    ) {}

    /**
     * Create a PITCH & THREAD order atomically from a customer's cart and reserve branch stock
     * according to the payment method's policy (15-min Paystack hold vs configurable offline deadline).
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
                'payment_method' => 'The selected payment method is not enabled for PITCH & THREAD.',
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
                    'cart' => 'Your jersey cart is empty.',
                ]);
            }

            $subtotal = 0.0;
            $preparedItems = [];
            $variationQuantities = [];

            foreach ($cart->items as $cartItem) {
                $variation = $cartItem->itemable;
                if (! $variation instanceof JerseyVariation || ! $variation->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => 'Cart contains an invalid or inactive jersey variation.',
                    ]);
                }

                $variation->loadMissing('product');
                $product = $variation->product;

                if ($product === null || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'cart' => 'One or more jerseys in your cart are no longer active.',
                    ]);
                }

                $unitPrice = $variation->effectivePrice();
                $lineTotal = round($unitPrice * $cartItem->quantity, 2);
                $subtotal += $lineTotal;
                $variationQuantities[$variation->id] = ($variationQuantities[$variation->id] ?? 0) + $cartItem->quantity;

                $preparedItems[] = [
                    'itemable_type' => JerseyVariation::class,
                    'itemable_id' => $variation->id,
                    'item_name_snapshot' => $product->name,
                    'variation_snapshot' => [
                        'sku' => $variation->sku,
                        'size' => $variation->size,
                        'edition' => $variation->edition,
                        'color' => $variation->color,
                    ],
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'special_instructions' => $cartItem->notes,
                ];
            }

            $subtotal = round($subtotal, 2);
            $total = round($subtotal + $deliveryFee, 2);

            $isOnline = $paymentMethod === PaymentMethod::Paystack;
            $paymentStatus = $isOnline ? PaymentStatus::Pending : PaymentStatus::Unpaid;

            $order = Order::query()->create([
                'order_number' => 'PT-'.strtoupper(substr($branch->slug, 0, 3)).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(4)),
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
                'notes' => 'Jersey order placed.',
                'created_at' => now(),
            ]);

            // Apply dual-policy stock reservation atomically inside the same transaction
            if ($isOnline) {
                $ttlMinutes = (int) config('platform.paystack_reservation_ttl_minutes', 15);
                $this->inventoryService->reserveForOrder(
                    $order,
                    $branch,
                    $variationQuantities,
                    InventoryReservationType::OnlineCheckout,
                    now()->addMinutes($ttlMinutes),
                    $user,
                );
            } else {
                $deadlineHours = (int) ($business->offline_confirmation_deadline_hours
                    ?? config('platform.offline_confirmation_deadline_hours', 24));
                $this->inventoryService->reserveForOrder(
                    $order,
                    $branch,
                    $variationQuantities,
                    InventoryReservationType::OfflineConfirmation,
                    now()->addHours($deadlineHours),
                    $user,
                );
            }

            $this->cartService->clear($cart);

            return $order->fresh(['items', 'branch', 'deliveryZone', 'statusHistories', 'inventoryReservations']) ?? $order;
        });
    }

    /**
     * Confirm a pending Pay on Delivery / Pay on Pickup jersey order:
     * permanently deducts reserved stock and transitions pending -> confirmed.
     */
    public function confirmOfflineOrder(Order $order, User $staff, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $staff, $notes): Order {
            $converted = $this->inventoryService->convertReservationsToSale(
                $order,
                $staff,
                'Offline jersey order confirmed by staff.',
            );

            if (! $converted) {
                throw ValidationException::withMessages([
                    'order' => 'No active stock reservation found for this order. Check inventory before confirming.',
                ]);
            }

            return $this->orderStatusService->transition(
                $order,
                OrderStatus::Confirmed,
                $staff,
                $notes ?? 'Confirmed by staff and stock permanently deducted.',
            );
        });
    }

    /**
     * Cancel a jersey order and release any active stock reservations.
     */
    public function cancelOrder(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            $this->inventoryService->releaseReservations(
                $order,
                InventoryReservationStatus::Released,
                $actor,
                "Order cancelled: {$reason}",
            );

            return $this->orderStatusService->transition($order, OrderStatus::Cancelled, $actor, $reason);
        });
    }
}
