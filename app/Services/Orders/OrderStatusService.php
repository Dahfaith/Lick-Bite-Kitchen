<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderStatusService
{
    public function transition(Order $order, OrderStatus $nextStatus, ?User $actor = null, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $nextStatus, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === $nextStatus) {
                return $locked;
            }

            if (! $locked->status->canTransitionTo($nextStatus, $locked->fulfillment_method)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot transition {$locked->fulfillment_method->value} order from {$locked->status->value} to {$nextStatus->value}.",
                ]);
            }

            $fromStatus = $locked->status;
            $updates = ['status' => $nextStatus];

            if ($nextStatus === OrderStatus::Confirmed && $locked->confirmed_at === null) {
                $updates['confirmed_at'] = now();
            }

            if ($nextStatus === OrderStatus::Completed && $locked->completed_at === null) {
                $updates['completed_at'] = now();
            }

            if ($nextStatus === OrderStatus::Cancelled && $locked->cancelled_at === null) {
                $updates['cancelled_at'] = now();
                if ($notes !== null) {
                    $updates['cancellation_reason'] = $notes;
                }
            }

            $locked->update($updates);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => $nextStatus,
                'changed_by_user_id' => $actor?->id,
                'notes' => $notes,
                'created_at' => now(),
            ]);

            return $locked->fresh(['statusHistories']) ?? $locked;
        });
    }
}
