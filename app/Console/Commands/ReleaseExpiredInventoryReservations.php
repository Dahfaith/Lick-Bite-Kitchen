<?php

namespace App\Console\Commands;

use App\Enums\BusinessCode;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryReservationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\InventoryReservation;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Notifications\PendingOrderEscalationNotification;
use App\Services\Jersey\InventoryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class ReleaseExpiredInventoryReservations extends Command
{
    protected $signature = 'inventory:release-expired';

    protected $description = 'Release expired online (15m) and offline confirmation jersey stock holds and escalate overdue orders.';

    public function handle(InventoryService $inventoryService): int
    {
        $releasedOnline = 0;
        $releasedOffline = 0;
        $escalatedOffline = 0;

        // 1. Release expired online_checkout (15-min Paystack) and offline_confirmation holds
        $expiredOrderIds = InventoryReservation::query()
            ->where('status', InventoryReservationStatus::Active->value)
            ->where('expires_at', '<=', now())
            ->distinct()
            ->pluck('order_id')
            ->all();

        foreach ($expiredOrderIds as $orderId) {
            $wasOffline = false;
            $cancelledOrder = null;

            DB::transaction(function () use ($orderId, $inventoryService, &$releasedOnline, &$releasedOffline, &$wasOffline, &$cancelledOrder): void {
                /** @var Order|null $order */
                $order = Order::query()->whereKey($orderId)->lockForUpdate()->first();
                if ($order === null) {
                    return;
                }

                $firstActive = InventoryReservation::query()
                    ->where('order_id', $order->id)
                    ->where('status', InventoryReservationStatus::Active->value)
                    ->where('expires_at', '<=', now())
                    ->first();

                if ($firstActive === null) {
                    return;
                }

                $wasOffline = $firstActive->reservation_type === InventoryReservationType::OfflineConfirmation;
                $reason = $wasOffline
                    ? 'Offline order confirmation deadline elapsed; reserved stock automatically released.'
                    : '15-minute online Paystack checkout hold expired; reserved stock automatically released.';

                $count = $inventoryService->releaseReservations(
                    $order,
                    InventoryReservationStatus::Expired,
                    null,
                    $reason,
                );

                if ($count === 0) {
                    return;
                }

                if ($wasOffline) {
                    $releasedOffline++;
                } else {
                    $releasedOnline++;
                }

                // Never cancel an order whose payment was already verified as paid
                if ($order->status === OrderStatus::Pending && $order->payment_status !== PaymentStatus::Paid) {
                    $order->update([
                        'status' => OrderStatus::Cancelled,
                        'payment_status' => $wasOffline ? $order->payment_status : PaymentStatus::Failed,
                        'cancelled_at' => now(),
                        'cancellation_reason' => $reason,
                    ]);

                    if (! $wasOffline) {
                        $order->payments()
                            ->where('status', PaymentStatus::Pending->value)
                            ->update(['status' => PaymentStatus::Failed->value]);
                    }

                    OrderStatusHistory::query()->create([
                        'order_id' => $order->id,
                        'from_status' => OrderStatus::Pending,
                        'to_status' => OrderStatus::Cancelled,
                        'changed_by_user_id' => null,
                        'notes' => $reason,
                        'created_at' => now(),
                    ]);

                    $cancelledOrder = $order->fresh();
                }
            });

            if ($wasOffline && $cancelledOrder instanceof Order) {
                $this->notifyBranchManagement($cancelledOrder, 'expired_released');
            }
        }

        // 2. Escalate active offline_confirmation reservations that have elapsed >= 75% of their deadline
        $activeOffline = InventoryReservation::query()
            ->where('status', InventoryReservationStatus::Active->value)
            ->where('reservation_type', InventoryReservationType::OfflineConfirmation->value)
            ->whereNull('escalated_at')
            ->where('expires_at', '>', now())
            ->with('order')
            ->get();

        $escalatedOrderIds = [];

        foreach ($activeOffline as $reservation) {
            $totalSeconds = max(1, $reservation->created_at->diffInSeconds($reservation->expires_at));
            $elapsedSeconds = $reservation->created_at->diffInSeconds(now());

            if (($elapsedSeconds / $totalSeconds) >= 0.75) {
                $reservation->update(['escalated_at' => now()]);

                if ($reservation->order instanceof Order && ! in_array($reservation->order_id, $escalatedOrderIds, true)) {
                    $escalatedOrderIds[] = $reservation->order_id;
                    $escalatedOffline++;
                    $this->notifyBranchManagement($reservation->order, 'approaching_deadline');
                }
            }
        }

        $this->info("Released {$releasedOnline} online, {$releasedOffline} offline; escalated {$escalatedOffline} offline orders.");

        return self::SUCCESS;
    }

    private function notifyBranchManagement(Order $order, string $stage): void
    {
        $recipients = User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($order): void {
                $query->role([UserRole::SuperAdmin->value, UserRole::JerseyStoreManager->value])
                    ->orWhere(function ($sub) use ($order): void {
                        $sub->role(UserRole::BranchManager->value)
                            ->whereHas('branchAssignments', fn ($ba) => $ba->where('branch_id', $order->branch_id));
                    });
            })
            ->get()
            ->filter(fn (User $u): bool => $u->hasBusinessAccess(BusinessCode::PitchAndThread));

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new PendingOrderEscalationNotification($order, $stage));
        }
    }
}
