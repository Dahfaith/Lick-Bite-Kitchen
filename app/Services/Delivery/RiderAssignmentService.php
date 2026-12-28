<?php

namespace App\Services\Delivery;

use App\Enums\DeliveryAssignmentStatus;
use App\Enums\FulfillmentMethod;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Rider;
use App\Models\RiderAssignment;
use App\Models\User;
use App\Notifications\DeliveryEventNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class RiderAssignmentService
{
    /**
     * Manually assign or reassign a rider to a delivery order.
     */
    public function assign(Order $order, Rider $rider, User $actor, ?string $notes = null): RiderAssignment
    {
        if ($order->fulfillment_method !== FulfillmentMethod::Delivery) {
            throw ValidationException::withMessages([
                'order_id' => 'Only delivery orders can be assigned to a dispatch rider.',
            ]);
        }

        if (in_array($order->status, [
            OrderStatus::ReadyForPickup,
            OrderStatus::Delivered,
            OrderStatus::Completed,
            OrderStatus::Cancelled,
            OrderStatus::RequiresAttention,
        ], true)) {
            throw ValidationException::withMessages([
                'order_id' => "Orders in status '{$order->status->label()}' cannot be assigned to a rider.",
            ]);
        }

        if (! $rider->is_active) {
            throw ValidationException::withMessages([
                'rider_id' => 'Inactive riders cannot be assigned to deliveries.',
            ]);
        }

        if (! $rider->is_available) {
            throw ValidationException::withMessages([
                'rider_id' => 'This rider is currently unavailable for dispatch.',
            ]);
        }

        if ($rider->branch_id !== $order->branch_id) {
            throw ValidationException::withMessages([
                'rider_id' => 'The selected rider does not belong to this order\'s branch.',
            ]);
        }

        if ($rider->business_id !== null && $rider->business_id !== $order->business_id) {
            throw ValidationException::withMessages([
                'rider_id' => 'The selected rider is restricted to a different business.',
            ]);
        }

        /** @var array{assignment: RiderAssignment, event: string|null, previous_rider_user: User|null} $result */
        $result = DB::transaction(function () use ($order, $rider, $actor, $notes): array {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            /** @var RiderAssignment|null $existing */
            $existing = RiderAssignment::query()
                ->where('order_id', $lockedOrder->id)
                ->whereIn('status', DeliveryAssignmentStatus::activeValues())
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->rider_id === $rider->id) {
                return [
                    'assignment' => $existing,
                    'event' => null,
                    'previous_rider_user' => null,
                ];
            }

            $isReassignment = false;
            $previousRiderUser = null;

            if ($existing !== null) {
                $isReassignment = true;
                $previousRiderUser = $existing->rider?->user;

                $existing->update([
                    'status' => DeliveryAssignmentStatus::Cancelled,
                    'cancelled_at' => now(),
                    'notes' => trim(($existing->notes ? $existing->notes."\n" : '').'Reassigned by '.$actor->name.'.'),
                ]);
            }

            $eventType = $isReassignment ? 'reassigned' : 'assigned';

            $assignment = RiderAssignment::query()->create([
                'order_id' => $lockedOrder->id,
                'rider_id' => $rider->id,
                'assigned_by_user_id' => $actor->id,
                'status' => DeliveryAssignmentStatus::Assigned,
                'assigned_at' => now(),
                'notes' => $notes,
                'last_notified_status' => $eventType,
            ]);

            $previousOrderStatus = $lockedOrder->status;

            if (in_array($lockedOrder->status, [OrderStatus::Pending, OrderStatus::Confirmed, OrderStatus::Processing], true)) {
                $lockedOrder->update([
                    'status' => OrderStatus::AssignedToRider,
                    'confirmed_at' => $lockedOrder->confirmed_at ?? now(),
                ]);
            }

            OrderStatusHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'from_status' => $previousOrderStatus,
                'to_status' => $lockedOrder->status,
                'changed_by_user_id' => $actor->id,
                'notes' => $isReassignment
                    ? "Delivery reassigned to rider {$rider->user?->name}."
                    : "Assigned to dispatch rider {$rider->user?->name}.",
                'created_at' => now(),
            ]);

            return [
                'assignment' => $assignment,
                'event' => $eventType,
                'previous_rider_user' => $previousRiderUser,
            ];
        });

        $assignment = $result['assignment']->fresh(['order.business', 'order.branch', 'order.user', 'rider.user']);
        assert($assignment instanceof RiderAssignment);

        if ($result['event'] !== null) {
            $this->dispatchAssignmentNotifications(
                $assignment,
                $result['event'],
                $result['previous_rider_user'],
            );
        }

        return $assignment;
    }

    /**
     * Advance a rider assignment through its validated delivery lifecycle.
     */
    public function transition(
        RiderAssignment $assignment,
        DeliveryAssignmentStatus $target,
        User $actor,
        ?string $failureReason = null,
        ?string $notes = null,
    ): RiderAssignment {
        if ($target === DeliveryAssignmentStatus::Failed && ($failureReason === null || trim($failureReason) === '')) {
            throw ValidationException::withMessages([
                'failure_reason' => 'A failure reason is required when reporting a failed delivery attempt.',
            ]);
        }

        /** @var array{assignment: RiderAssignment, notify_event: string|null, detail: string|null} $result */
        $result = DB::transaction(function () use ($assignment, $target, $actor, $failureReason, $notes): array {
            /** @var RiderAssignment $locked */
            $locked = RiderAssignment::query()->whereKey($assignment->id)->lockForUpdate()->firstOrFail();

            // Idempotent retry: already in target state -> do not throw or send duplicate notifications.
            if ($locked->status === $target) {
                return [
                    'assignment' => $locked,
                    'notify_event' => null,
                    'detail' => null,
                ];
            }

            if (! $locked->status->canTransitionTo($target)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition delivery from '{$locked->status->label()}' to '{$target->label()}'.",
                ]);
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::query()->whereKey($locked->order_id)->lockForUpdate()->firstOrFail();

            $updates = [
                'status' => $target,
            ];

            if ($notes !== null && trim($notes) !== '') {
                $updates['notes'] = trim(($locked->notes ? $locked->notes."\n" : '').$notes);
            }

            $detail = null;
            $notifyEvent = null;

            match ($target) {
                DeliveryAssignmentStatus::Accepted => $updates['accepted_at'] = now(),
                DeliveryAssignmentStatus::PickedUp => [
                    $updates['picked_up_at'] = now(),
                    $notifyEvent = 'picked_up',
                ],
                DeliveryAssignmentStatus::InTransit => [
                    $updates['in_transit_at'] = now(),
                    $notifyEvent = 'in_transit',
                ],
                DeliveryAssignmentStatus::Delivered => [
                    $updates['delivered_at'] = now(),
                    $notifyEvent = 'delivered',
                ],
                DeliveryAssignmentStatus::Failed => [
                    $updates['failed_at'] = now(),
                    $updates['failure_reason'] = trim((string) $failureReason),
                    $detail = 'Reason: '.trim((string) $failureReason),
                    $notifyEvent = 'failed',
                ],
                DeliveryAssignmentStatus::Cancelled => $updates['cancelled_at'] = now(),
                DeliveryAssignmentStatus::Assigned => null,
            };

            // Duplicate-notification guard persisted inside the locked transaction.
            $shouldNotify = $notifyEvent !== null && $locked->last_notified_status !== $notifyEvent;

            if ($shouldNotify) {
                $updates['last_notified_status'] = $notifyEvent;
            }

            $locked->update($updates);

            $previousOrderStatus = $lockedOrder->status;
            $newOrderStatus = match ($target) {
                DeliveryAssignmentStatus::InTransit => OrderStatus::OutForDelivery,
                DeliveryAssignmentStatus::Delivered => OrderStatus::Delivered,
                DeliveryAssignmentStatus::Failed, DeliveryAssignmentStatus::Cancelled => OrderStatus::Processing,
                default => $lockedOrder->status,
            };

            if ($newOrderStatus !== $lockedOrder->status) {
                $lockedOrder->update(['status' => $newOrderStatus]);
            }

            $historyNote = match ($target) {
                DeliveryAssignmentStatus::Accepted => 'Dispatch rider accepted the delivery assignment.',
                DeliveryAssignmentStatus::PickedUp => 'Dispatch rider confirmed order pickup from branch.',
                DeliveryAssignmentStatus::InTransit => 'Dispatch rider started delivery (out for delivery).',
                DeliveryAssignmentStatus::Delivered => 'Dispatch rider marked the order as delivered.',
                DeliveryAssignmentStatus::Failed => 'Delivery attempt failed: '.trim((string) $failureReason),
                DeliveryAssignmentStatus::Cancelled => 'Delivery assignment was cancelled.',
                DeliveryAssignmentStatus::Assigned => 'Delivery assigned.',
            };

            OrderStatusHistory::query()->create([
                'order_id' => $lockedOrder->id,
                'from_status' => $previousOrderStatus,
                'to_status' => $lockedOrder->status,
                'changed_by_user_id' => $actor->id,
                'notes' => $historyNote,
                'created_at' => now(),
            ]);

            return [
                'assignment' => $locked,
                'notify_event' => $shouldNotify ? $notifyEvent : null,
                'detail' => $detail,
            ];
        });

        $fresh = $result['assignment']->fresh(['order.business', 'order.branch', 'order.user', 'rider.user']);
        assert($fresh instanceof RiderAssignment);

        if ($result['notify_event'] !== null) {
            $this->dispatchLifecycleNotifications($fresh, $result['notify_event'], $result['detail']);
        }

        return $fresh;
    }

    private function dispatchAssignmentNotifications(
        RiderAssignment $assignment,
        string $eventType,
        ?User $previousRiderUser = null,
    ): void {
        $order = $assignment->order;

        if ($order === null) {
            return;
        }

        // Notify assigned rider
        if ($assignment->rider?->user !== null) {
            $assignment->rider->user->notify(
                new DeliveryEventNotification($order, $assignment, $eventType, 'rider')
            );
        }

        // Notify previous rider on reassignment
        if ($previousRiderUser !== null) {
            $previousRiderUser->notify(
                new DeliveryEventNotification(
                    $order,
                    $assignment,
                    'reassigned',
                    'rider',
                    "Order {$order->order_number} has been reassigned to another dispatch rider."
                )
            );
        }

        // Notify customer
        $this->notifyCustomer($order, $assignment, $eventType);
    }

    private function dispatchLifecycleNotifications(
        RiderAssignment $assignment,
        string $eventType,
        ?string $detail = null,
    ): void {
        $order = $assignment->order;

        if ($order === null) {
            return;
        }

        $this->notifyCustomer($order, $assignment, $eventType, $detail);

        // On failed delivery attempts, alert branch/super admins so they can follow up or reassign.
        if ($eventType === 'failed') {
            $managers = User::query()
                ->where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->whereIn('name', [
                    UserRole::SuperAdmin->value,
                    UserRole::BranchManager->value,
                ]))
                ->get()
                ->filter(fn (User $u): bool => $u->hasBranchAccess($order->branch_id, $order->business_id));

            if ($managers->isNotEmpty()) {
                Notification::send(
                    $managers,
                    new DeliveryEventNotification($order, $assignment, 'failed', 'manager', $detail)
                );
            }
        }
    }

    private function notifyCustomer(
        Order $order,
        RiderAssignment $assignment,
        string $eventType,
        ?string $detail = null,
    ): void {
        $notification = new DeliveryEventNotification($order, $assignment, $eventType, 'customer', $detail);

        if ($order->user !== null) {
            $order->user->notify($notification);

            return;
        }

        if ($order->customer_email !== '') {
            Notification::route('mail', $order->customer_email)->notify($notification);
        }
    }
}
