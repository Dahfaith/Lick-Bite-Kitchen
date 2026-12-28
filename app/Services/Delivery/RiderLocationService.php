<?php

namespace App\Services\Delivery;

use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\RiderLocation;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class RiderLocationService
{
    /**
     * Persist a validated GPS coordinate update from an active assigned rider.
     */
    public function recordLocation(
        RiderAssignment $assignment,
        Rider $rider,
        float $latitude,
        float $longitude,
        ?float $accuracyMeters = null,
        ?float $heading = null,
        ?DateTimeInterface $recordedAt = null,
    ): RiderLocation {
        if (! $rider->is_active || $assignment->rider_id !== $rider->id) {
            throw new AuthorizationException('You are not authorised to submit GPS updates for this delivery.');
        }

        $order = $assignment->order;

        if ($order === null || in_array($order->status, [
            OrderStatus::Delivered,
            OrderStatus::Completed,
            OrderStatus::Cancelled,
        ], true)) {
            throw ValidationException::withMessages([
                'location' => 'GPS tracking is stopped because this order is already completed or cancelled.',
            ]);
        }

        if (! $assignment->status->isActiveForTracking()) {
            throw ValidationException::withMessages([
                'location' => 'GPS sharing is only permitted after pickup and while out for delivery.',
            ]);
        }

        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            throw ValidationException::withMessages([
                'location' => 'Invalid GPS coordinates.',
            ]);
        }

        $timestamp = $recordedAt ?? now();

        return RiderLocation::query()->create([
            'rider_id' => $rider->id,
            'rider_assignment_id' => $assignment->id,
            'latitude' => number_format($latitude, 7, '.', ''),
            'longitude' => number_format($longitude, 7, '.', ''),
            'accuracy_meters' => $accuracyMeters,
            'heading' => $heading,
            'recorded_at' => $timestamp,
            'created_at' => now(),
        ]);
    }

    /**
     * Build a safe, privacy-preserving customer tracking snapshot for an order.
     *
     * @return array<string, mixed>
     */
    public function trackingSnapshot(Order $order): array
    {
        $threshold = (int) config('platform.stale_gps_threshold_seconds', 90);

        if ($order->fulfillment_method !== FulfillmentMethod::Delivery) {
            return [
                'is_delivery' => false,
                'tracking_active' => false,
                'gps_state' => 'not_applicable',
                'stale_threshold_seconds' => $threshold,
                'last_updated_at' => null,
                'age_seconds' => null,
                'rider' => null,
                'assignment_status' => null,
                'assignment_status_label' => null,
                'location' => null,
            ];
        }

        // Stop customer-facing tracking once delivered, completed, or cancelled.
        if (in_array($order->status, [
            OrderStatus::Delivered,
            OrderStatus::Completed,
            OrderStatus::Cancelled,
        ], true)) {
            return [
                'is_delivery' => true,
                'tracking_active' => false,
                'gps_state' => 'stopped',
                'stale_threshold_seconds' => $threshold,
                'last_updated_at' => null,
                'age_seconds' => null,
                'rider' => null,
                'assignment_status' => null,
                'assignment_status_label' => null,
                'location' => null,
            ];
        }

        $assignment = $order->activeRiderAssignment()
            ->with(['rider.user:id,name', 'latestLocation'])
            ->first();

        if ($assignment === null) {
            return [
                'is_delivery' => true,
                'tracking_active' => false,
                'gps_state' => 'unassigned',
                'stale_threshold_seconds' => $threshold,
                'last_updated_at' => null,
                'age_seconds' => null,
                'rider' => null,
                'assignment_status' => null,
                'assignment_status_label' => null,
                'location' => null,
            ];
        }

        $riderInfo = $assignment->rider !== null ? [
            'name' => $assignment->rider->user->name ?? 'Dispatch Rider',
            'vehicle_type' => $assignment->rider->vehicle_type,
            'phone' => $assignment->rider->phone,
        ] : null;

        if (! $assignment->status->isActiveForTracking()) {
            return [
                'is_delivery' => true,
                'tracking_active' => false,
                'gps_state' => 'awaiting_pickup',
                'stale_threshold_seconds' => $threshold,
                'last_updated_at' => null,
                'age_seconds' => null,
                'rider' => $riderInfo,
                'assignment_status' => $assignment->status->value,
                'assignment_status_label' => $assignment->status->label(),
                'location' => null,
            ];
        }

        $latest = $assignment->latestLocation;

        if ($latest === null) {
            return [
                'is_delivery' => true,
                'tracking_active' => true,
                'gps_state' => 'unavailable',
                'stale_threshold_seconds' => $threshold,
                'last_updated_at' => null,
                'age_seconds' => null,
                'rider' => $riderInfo,
                'assignment_status' => $assignment->status->value,
                'assignment_status_label' => $assignment->status->label(),
                'location' => null,
            ];
        }

        $ageSeconds = max(0, (int) $latest->recorded_at->diffInSeconds(now()));
        $gpsState = $ageSeconds > $threshold ? 'stale' : 'live';

        return [
            'is_delivery' => true,
            'tracking_active' => true,
            'gps_state' => $gpsState,
            'stale_threshold_seconds' => $threshold,
            'last_updated_at' => $latest->recorded_at->toIso8601String(),
            'age_seconds' => $ageSeconds,
            'rider' => $riderInfo,
            'assignment_status' => $assignment->status->value,
            'assignment_status_label' => $assignment->status->label(),
            'location' => [
                'latitude' => (float) $latest->latitude,
                'longitude' => (float) $latest->longitude,
                'accuracy_meters' => $latest->accuracy_meters,
                'heading' => $latest->heading,
            ],
        ];
    }

    /**
     * Evaluate GPS freshness state for admin/dispatch views.
     */
    public function freshnessState(?RiderLocation $location): string
    {
        if ($location === null) {
            return 'unavailable';
        }

        $threshold = (int) config('platform.stale_gps_threshold_seconds', 90);
        $ageSeconds = max(0, (int) $location->recorded_at->diffInSeconds(now()));

        return $ageSeconds > $threshold ? 'stale' : 'live';
    }
}
