<?php

namespace App\Http\Controllers\Kitchen;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Order;
use App\Models\User;
use App\Services\Delivery\RiderLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderTrackingController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $kitchenId = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->when($kitchenId !== null, fn ($q) => $q->where('business_id', $kitchenId))
            ->with(['branch:id,name,city'])
            ->withCount('items')
            ->latest('placed_at')
            ->get()
            ->map(fn (Order $order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'tracking_token' => $order->guest_tracking_token,
                'branch' => $order->branch?->name,
                'fulfillment_method' => $order->fulfillment_method->label(),
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'payment_method' => $order->payment_method->label(),
                'payment_status' => $order->payment_status->value,
                'payment_status_label' => $order->payment_status->label(),
                'total' => (float) $order->total,
                'items_count' => $order->items_count,
                'placed_at' => $order->placed_at->toIso8601String(),
            ]);

        return Inertia::render('kitchen/orders', [
            'orders' => $orders,
        ]);
    }

    public function show(Order $order): Response
    {
        Gate::authorize('view', $order);

        return $this->renderTrackingPage($order);
    }

    public function trackByToken(string $token): Response
    {
        $order = Order::query()
            ->where('guest_tracking_token', $token)
            ->firstOrFail();

        return $this->renderTrackingPage($order);
    }

    public function trackingByToken(string $token, RiderLocationService $locationService): JsonResponse
    {
        $kitchenId = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');

        $order = Order::query()
            ->where('guest_tracking_token', $token)
            ->when($kitchenId !== null, fn ($q) => $q->where('business_id', $kitchenId))
            ->firstOrFail();

        return response()->json([
            'order_status' => $order->status->value,
            'order_status_label' => $order->status->label(),
            'tracking' => $locationService->trackingSnapshot($order),
        ]);
    }

    public function trackingForOrder(Order $order, RiderLocationService $locationService): JsonResponse
    {
        Gate::authorize('view', $order);

        return response()->json([
            'order_status' => $order->status->value,
            'order_status_label' => $order->status->label(),
            'tracking' => $locationService->trackingSnapshot($order),
        ]);
    }

    private function renderTrackingPage(Order $order): Response
    {
        $order->load(['branch:id,name,city,phone', 'deliveryZone:id,name,estimated_minutes', 'items', 'statusHistories']);
        $tracking = app(RiderLocationService::class)->trackingSnapshot($order);

        return Inertia::render('kitchen/track', [
            'tracking' => $tracking,
            'order' => [
                'order_number' => $order->order_number,
                'tracking_token' => $order->guest_tracking_token,
                'branch' => $order->branch?->only(['name', 'city', 'phone']),
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'fulfillment_method' => $order->fulfillment_method->value,
                'fulfillment_label' => $order->fulfillment_method->label(),
                'delivery_zone' => $order->deliveryZone?->only(['name', 'estimated_minutes']),
                'delivery_address' => $order->delivery_address_snapshot,
                'delivery_instructions' => $order->delivery_instructions,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'payment_method' => $order->payment_method->label(),
                'payment_status' => $order->payment_status->value,
                'payment_status_label' => $order->payment_status->label(),
                'subtotal' => (float) $order->subtotal,
                'delivery_fee' => (float) $order->delivery_fee,
                'total' => (float) $order->total,
                'placed_at' => $order->placed_at->toIso8601String(),
                'items' => $order->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'name' => $item->item_name_snapshot,
                    'quantity' => $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'line_total' => (float) $item->line_total,
                    'special_instructions' => $item->special_instructions,
                ])->values()->all(),
                'history' => $order->statusHistories->map(fn ($h): array => [
                    'status' => $h->to_status->value,
                    'label' => $h->to_status->label(),
                    'notes' => $h->notes,
                    'created_at' => $h->created_at->toIso8601String(),
                ])->values()->all(),
            ],
        ]);
    }
}
