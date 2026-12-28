<?php

namespace App\Http\Controllers\Rider;

use App\Enums\DeliveryAssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rider\StoreRiderLocationRequest;
use App\Http\Requests\Rider\UpdateDeliveryStatusRequest;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\User;
use App\Services\Delivery\RiderAssignmentService;
use App\Services\Delivery\RiderLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RiderDeliveryController extends Controller
{
    public function index(Request $request): Response
    {
        $rider = $this->resolveActiveRider($request);

        $rider->load(['branch:id,name,city,phone', 'business:id,name,code', 'latestLocation']);

        $activeAssignments = $rider->assignments()
            ->whereIn('status', DeliveryAssignmentStatus::activeValues())
            ->with([
                'order:id,order_number,business_id,branch_id,customer_name,customer_phone,delivery_zone_id,delivery_address_snapshot,delivery_instructions,payment_method,payment_status,total,status,placed_at',
                'order.business:id,name,code',
                'order.branch:id,name,city',
                'order.deliveryZone:id,name',
                'latestLocation',
            ])
            ->orderByDesc('assigned_at')
            ->get()
            ->map(fn (RiderAssignment $a): array => $this->formatAssignmentSummary($a))
            ->values()
            ->all();

        $recentHistory = $rider->assignments()
            ->whereIn('status', [
                DeliveryAssignmentStatus::Delivered->value,
                DeliveryAssignmentStatus::Failed->value,
                DeliveryAssignmentStatus::Cancelled->value,
            ])
            ->with([
                'order:id,order_number,business_id,branch_id,customer_name,total,status',
                'order.business:id,name,code',
                'order.branch:id,name,city',
            ])
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get()
            ->map(fn (RiderAssignment $a): array => [
                'id' => $a->id,
                'status' => $a->status->value,
                'status_label' => $a->status->label(),
                'order_number' => $a->order?->order_number,
                'business_name' => $a->order?->business?->name,
                'branch_name' => $a->order?->branch?->name,
                'customer_name' => $a->order?->customer_name,
                'failure_reason' => $a->failure_reason,
                'completed_at' => ($a->delivered_at ?? $a->failed_at ?? $a->cancelled_at ?? $a->updated_at)?->toIso8601String(),
            ])
            ->values()
            ->all();

        $deliveredCount = $rider->assignments()->where('status', DeliveryAssignmentStatus::Delivered->value)->count();
        $failedCount = $rider->assignments()->where('status', DeliveryAssignmentStatus::Failed->value)->count();

        return Inertia::render('rider/home', [
            'rider' => [
                'id' => $rider->id,
                'name' => $request->user()?->name,
                'phone' => $rider->phone,
                'vehicle_type' => $rider->vehicle_type,
                'plate_number' => $rider->plate_number,
                'is_available' => $rider->is_available,
                'branch' => $rider->branch?->only(['id', 'name', 'city', 'phone']),
                'business' => $rider->business?->only(['id', 'name', 'code']),
            ],
            'stats' => [
                'active' => count($activeAssignments),
                'delivered' => $deliveredCount,
                'failed' => $failedCount,
            ],
            'activeAssignments' => $activeAssignments,
            'recentHistory' => $recentHistory,
        ]);
    }

    public function toggleAvailability(Request $request): RedirectResponse
    {
        $rider = $this->resolveActiveRider($request);

        $rider->update([
            'is_available' => ! $rider->is_available,
        ]);

        return back()->with('status', $rider->is_available
            ? 'You are now marked as available for dispatch.'
            : 'You are now marked as unavailable for new assignments.'
        );
    }

    public function show(
        Request $request,
        RiderAssignment $assignment,
        RiderLocationService $locationService,
    ): Response {
        $this->resolveActiveRider($request);
        Gate::authorize('updateAsRider', $assignment);

        $assignment->load([
            'order.business:id,name,code',
            'order.branch:id,name,city,phone',
            'order.deliveryZone:id,name,estimated_minutes',
            'order.items',
            'latestLocation',
        ]);

        $order = $assignment->order;
        $latest = $assignment->latestLocation;

        return Inertia::render('rider/delivery', [
            'assignment' => [
                'id' => $assignment->id,
                'status' => $assignment->status->value,
                'status_label' => $assignment->status->label(),
                'can_share_gps' => $assignment->status->isActiveForTracking(),
                'allowed_next_statuses' => array_map(
                    fn (DeliveryAssignmentStatus $s): array => [
                        'value' => $s->value,
                        'label' => $s->label(),
                    ],
                    array_values(array_filter(
                        $assignment->status->allowedNextStatuses(),
                        fn (DeliveryAssignmentStatus $s): bool => $s !== DeliveryAssignmentStatus::Cancelled
                    ))
                ),
                'assigned_at' => $assignment->assigned_at->toIso8601String(),
                'accepted_at' => $assignment->accepted_at?->toIso8601String(),
                'picked_up_at' => $assignment->picked_up_at?->toIso8601String(),
                'in_transit_at' => $assignment->in_transit_at?->toIso8601String(),
                'delivered_at' => $assignment->delivered_at?->toIso8601String(),
                'failed_at' => $assignment->failed_at?->toIso8601String(),
                'failure_reason' => $assignment->failure_reason,
                'notes' => $assignment->notes,
                'gps' => [
                    'state' => $locationService->freshnessState($latest),
                    'stale_threshold_seconds' => (int) config('platform.stale_gps_threshold_seconds', 90),
                    'last_updated_at' => $latest?->recorded_at->toIso8601String(),
                    'latitude' => $latest !== null ? (float) $latest->latitude : null,
                    'longitude' => $latest !== null ? (float) $latest->longitude : null,
                ],
            ],
            'order' => $order !== null ? [
                'order_number' => $order->order_number,
                'business_name' => $order->business?->name,
                'business_code' => $order->business?->code->value,
                'branch' => $order->branch?->only(['name', 'city', 'phone']),
                'customer_name' => $order->customer_name,
                // Only expose customer phone while the delivery is actively in progress
                'customer_phone' => in_array($assignment->status->value, DeliveryAssignmentStatus::activeValues(), true)
                    ? $order->customer_phone
                    : null,
                'delivery_zone' => $order->deliveryZone?->only(['name', 'estimated_minutes']),
                'delivery_address' => $order->delivery_address_snapshot,
                'delivery_instructions' => $order->delivery_instructions,
                'payment_method' => $order->payment_method->label(),
                'payment_status' => $order->payment_status->value,
                'payment_status_label' => $order->payment_status->label(),
                'total' => (float) $order->total,
                'items' => $order->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'name' => $item->item_name_snapshot,
                    'quantity' => $item->quantity,
                ])->values()->all(),
            ] : null,
        ]);
    }

    public function updateStatus(
        UpdateDeliveryStatusRequest $request,
        RiderAssignment $assignment,
        RiderAssignmentService $service,
    ): RedirectResponse {
        $this->resolveActiveRider($request);
        Gate::authorize('updateAsRider', $assignment);

        /** @var User $actor */
        $actor = $request->user();
        $target = DeliveryAssignmentStatus::from((string) $request->validated('status'));

        $service->transition(
            $assignment,
            $target,
            $actor,
            $request->validated('failure_reason'),
            $request->validated('notes'),
        );

        return back()->with('status', "Delivery status updated to {$target->label()}.");
    }

    public function storeLocation(
        StoreRiderLocationRequest $request,
        RiderAssignment $assignment,
        RiderLocationService $locationService,
    ): JsonResponse {
        $rider = $this->resolveActiveRider($request);
        Gate::authorize('updateAsRider', $assignment);

        $location = $locationService->recordLocation(
            $assignment,
            $rider,
            (float) $request->validated('latitude'),
            (float) $request->validated('longitude'),
            $request->validated('accuracy_meters') !== null ? (float) $request->validated('accuracy_meters') : null,
            $request->validated('heading') !== null ? (float) $request->validated('heading') : null,
        );

        return response()->json([
            'ok' => true,
            'gps_state' => 'live',
            'recorded_at' => $location->recorded_at->toIso8601String(),
            'latitude' => (float) $location->latitude,
            'longitude' => (float) $location->longitude,
        ]);
    }

    private function resolveActiveRider(Request $request): Rider
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->is_active || ! $user->can('rider.deliveries.manage')) {
            abort(403, 'You do not have permission to access the dispatch rider portal.');
        }

        $rider = $user->riderProfile()->first();

        if ($rider === null || ! $rider->is_active) {
            abort(403, 'Your dispatch rider profile is inactive or not configured.');
        }

        return $rider;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAssignmentSummary(RiderAssignment $assignment): array
    {
        $order = $assignment->order;
        $address = $order?->delivery_address_snapshot;

        return [
            'id' => $assignment->id,
            'status' => $assignment->status->value,
            'status_label' => $assignment->status->label(),
            'can_share_gps' => $assignment->status->isActiveForTracking(),
            'assigned_at' => $assignment->assigned_at->toIso8601String(),
            'order_number' => $order?->order_number,
            'business_name' => $order?->business?->name,
            'business_code' => $order?->business?->code->value,
            'branch_name' => $order?->branch?->name,
            'customer_name' => $order?->customer_name,
            'delivery_zone' => $order?->deliveryZone?->name,
            'address_line' => is_array($address) ? ($address['address_line_1'] ?? null) : null,
            'city' => is_array($address) ? ($address['city'] ?? null) : null,
            'payment_method' => $order?->payment_method->label(),
            'payment_status' => $order?->payment_status->value,
            'total' => $order !== null ? (float) $order->total : 0.0,
        ];
    }
}
