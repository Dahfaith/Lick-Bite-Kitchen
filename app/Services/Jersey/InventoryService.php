<?php

namespace App\Services\Jersey;

use App\Enums\BusinessCode;
use App\Enums\InventoryAdjustmentType;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryReservationType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\InventoryAdjustment;
use App\Models\InventoryReservation;
use App\Models\JerseyVariation;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Notifications\OrderRequiresAttentionNotification;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Reserve branch stock atomically for an order using PostgreSQL row-level locking
     * in ascending branch_inventory_id order to prevent overselling and deadlocks.
     *
     * @param  array<int, int>  $variationQuantities  Map of [jersey_variation_id => quantity]
     */
    public function reserveForOrder(
        Order $order,
        Branch $branch,
        array $variationQuantities,
        InventoryReservationType $type,
        DateTimeInterface $expiresAt,
        ?User $actor = null,
    ): void {
        if ($variationQuantities === []) {
            return;
        }

        DB::transaction(function () use ($order, $branch, $variationQuantities, $type, $expiresAt, $actor): void {
            $variationIds = array_keys($variationQuantities);

            /** @var Collection<int, BranchInventory> $inventories */
            $inventories = BranchInventory::query()
                ->where('branch_id', $branch->id)
                ->whereIn('jersey_variation_id', $variationIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('jersey_variation_id');

            foreach ($variationQuantities as $variationId => $qty) {
                $inventory = $inventories->get($variationId);

                if (! $inventory instanceof BranchInventory || $inventory->availableQuantity() < $qty) {
                    $available = $inventory instanceof BranchInventory ? $inventory->availableQuantity() : 0;

                    throw ValidationException::withMessages([
                        'cart' => "Insufficient stock at {$branch->name} branch (available: {$available}, requested: {$qty}).",
                    ]);
                }
            }

            foreach ($variationQuantities as $variationId => $qty) {
                /** @var BranchInventory $inventory */
                $inventory = $inventories->get($variationId);
                $before = $inventory->quantity;

                $inventory->update([
                    'reserved_quantity' => $inventory->reserved_quantity + $qty,
                ]);

                InventoryReservation::query()->create([
                    'branch_inventory_id' => $inventory->id,
                    'order_id' => $order->id,
                    'reservation_type' => $type,
                    'quantity' => $qty,
                    'status' => InventoryReservationStatus::Active,
                    'expires_at' => $expiresAt,
                ]);

                InventoryAdjustment::query()->create([
                    'branch_inventory_id' => $inventory->id,
                    'user_id' => $actor?->id,
                    'order_id' => $order->id,
                    'type' => InventoryAdjustmentType::Hold,
                    'quantity_change' => 0,
                    'quantity_before' => $before,
                    'quantity_after' => $before,
                    'reason' => "Reserved {$qty} unit(s) ({$type->value}) for order {$order->order_number}.",
                    'created_at' => now(),
                ]);
            }
        });
    }

    /**
     * Convert active reservations for an order into permanent stock deductions.
     * Returns true if active reservations were found and converted; false if none were active.
     */
    public function convertReservationsToSale(Order $order, ?User $actor = null, string $reason = 'Order confirmed and deducted.'): bool
    {
        return DB::transaction(function () use ($order, $actor, $reason): bool {
            $reservations = InventoryReservation::query()
                ->where('order_id', $order->id)
                ->where('status', InventoryReservationStatus::Active->value)
                ->orderBy('branch_inventory_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return false;
            }

            $inventoryIds = $reservations->pluck('branch_inventory_id')->unique()->sort()->values()->all();

            /** @var Collection<int, BranchInventory> $inventories */
            $inventories = BranchInventory::query()
                ->whereIn('id', $inventoryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($reservations as $reservation) {
                /** @var BranchInventory $inventory */
                $inventory = $inventories->get($reservation->branch_inventory_id);
                $before = $inventory->quantity;
                $after = $before - $reservation->quantity;

                $inventory->update([
                    'quantity' => $after,
                    'reserved_quantity' => max(0, $inventory->reserved_quantity - $reservation->quantity),
                ]);

                $reservation->update([
                    'status' => InventoryReservationStatus::Converted,
                    'resolved_at' => now(),
                ]);

                InventoryAdjustment::query()->create([
                    'branch_inventory_id' => $inventory->id,
                    'user_id' => $actor?->id,
                    'order_id' => $order->id,
                    'type' => InventoryAdjustmentType::Sale,
                    'quantity_change' => -$reservation->quantity,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'reason' => "{$reason} ({$order->order_number})",
                    'created_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Release all active reservations for an order (on cancellation, rejection, or expiry).
     */
    public function releaseReservations(
        Order $order,
        InventoryReservationStatus $targetStatus = InventoryReservationStatus::Released,
        ?User $actor = null,
        ?string $reason = null,
    ): int {
        return DB::transaction(function () use ($order, $targetStatus, $actor, $reason): int {
            $reservations = InventoryReservation::query()
                ->where('order_id', $order->id)
                ->where('status', InventoryReservationStatus::Active->value)
                ->orderBy('branch_inventory_id')
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                return 0;
            }

            $inventoryIds = $reservations->pluck('branch_inventory_id')->unique()->sort()->values()->all();

            /** @var Collection<int, BranchInventory> $inventories */
            $inventories = BranchInventory::query()
                ->whereIn('id', $inventoryIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $adjustmentType = $targetStatus === InventoryReservationStatus::Expired
                ? InventoryAdjustmentType::ExpiryRelease
                : InventoryAdjustmentType::Release;

            foreach ($reservations as $reservation) {
                /** @var BranchInventory $inventory */
                $inventory = $inventories->get($reservation->branch_inventory_id);
                $before = $inventory->quantity;

                $inventory->update([
                    'reserved_quantity' => max(0, $inventory->reserved_quantity - $reservation->quantity),
                ]);

                $reservation->update([
                    'status' => $targetStatus,
                    'resolved_at' => now(),
                ]);

                InventoryAdjustment::query()->create([
                    'branch_inventory_id' => $inventory->id,
                    'user_id' => $actor?->id,
                    'order_id' => $order->id,
                    'type' => $adjustmentType,
                    'quantity_change' => 0,
                    'quantity_before' => $before,
                    'quantity_after' => $before,
                    'reason' => $reason ?? "Released {$reservation->quantity} reserved unit(s) for order {$order->order_number}.",
                    'created_at' => now(),
                ]);
            }

            return $reservations->count();
        });
    }

    /**
     * Attempt to fulfill an order directly from available stock when a late Paystack
     * payment arrives after its 15-minute reservation already expired.
     * Returns true if stock was available and deducted; false if stock is gone (no partial deduction).
     */
    public function attemptLatePaymentFulfillment(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $order->load('items');
            $variationQuantities = [];

            foreach ($order->items as $item) {
                if ($item->itemable_type === JerseyVariation::class) {
                    $variationQuantities[$item->itemable_id] = ($variationQuantities[$item->itemable_id] ?? 0) + $item->quantity;
                }
            }

            if ($variationQuantities === []) {
                return true;
            }

            /** @var Collection<int, BranchInventory> $inventories */
            $inventories = BranchInventory::query()
                ->where('branch_id', $order->branch_id)
                ->whereIn('jersey_variation_id', array_keys($variationQuantities))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('jersey_variation_id');

            foreach ($variationQuantities as $variationId => $qty) {
                $inventory = $inventories->get($variationId);
                if (! $inventory instanceof BranchInventory || $inventory->availableQuantity() < $qty) {
                    return false;
                }
            }

            foreach ($variationQuantities as $variationId => $qty) {
                /** @var BranchInventory $inventory */
                $inventory = $inventories->get($variationId);
                $before = $inventory->quantity;
                $after = $before - $qty;

                $inventory->update(['quantity' => $after]);

                InventoryAdjustment::query()->create([
                    'branch_inventory_id' => $inventory->id,
                    'user_id' => null,
                    'order_id' => $order->id,
                    'type' => InventoryAdjustmentType::Sale,
                    'quantity_change' => -$qty,
                    'quantity_before' => $before,
                    'quantity_after' => $after,
                    'reason' => "Late Paystack payment fulfilled from available stock ({$order->order_number}).",
                    'created_at' => now(),
                ]);
            }

            return true;
        });
    }

    /**
     * Admin resolution: confirm a `requires_attention` order after restocking or transferring inventory.
     */
    public function resolveRequiresAttentionByConfirming(Order $order, User $actor, ?string $notes = null): Order
    {
        return DB::transaction(function () use ($order, $actor, $notes): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::RequiresAttention) {
                throw ValidationException::withMessages([
                    'status' => 'Only orders in requires_attention status can be resolved with this action.',
                ]);
            }

            if (! $this->attemptLatePaymentFulfillment($locked)) {
                throw ValidationException::withMessages([
                    'stock' => 'Insufficient available stock at this branch. Restock or transfer inventory before confirming.',
                ]);
            }

            $locked->update([
                'status' => OrderStatus::Confirmed,
                'confirmed_at' => now(),
            ]);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => OrderStatus::RequiresAttention,
                'to_status' => OrderStatus::Confirmed,
                'changed_by_user_id' => $actor->id,
                'notes' => $notes ?? 'Resolved after restock/transfer; stock deducted and order confirmed.',
                'created_at' => now(),
            ]);

            return $locked->fresh(['statusHistories']) ?? $locked;
        });
    }

    /**
     * Admin resolution: cancel a `requires_attention` order and optionally record a manual refund.
     */
    public function resolveRequiresAttentionByCancelling(
        Order $order,
        User $actor,
        string $reason,
        bool $markManuallyRefunded = false,
    ): Order {
        return DB::transaction(function () use ($order, $actor, $reason, $markManuallyRefunded): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::RequiresAttention) {
                throw ValidationException::withMessages([
                    'status' => 'Only orders in requires_attention status can be resolved with this action.',
                ]);
            }

            $updates = [
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ];

            if ($markManuallyRefunded) {
                $updates['payment_status'] = PaymentStatus::Refunded;
                $locked->payments()
                    ->where('status', PaymentStatus::Paid->value)
                    ->update(['status' => PaymentStatus::Refunded->value]);
            }

            $locked->update($updates);

            OrderStatusHistory::query()->create([
                'order_id' => $locked->id,
                'from_status' => OrderStatus::RequiresAttention,
                'to_status' => OrderStatus::Cancelled,
                'changed_by_user_id' => $actor->id,
                'notes' => $markManuallyRefunded
                    ? "Cancelled and marked manually refunded: {$reason}"
                    : "Cancelled pending manual refund: {$reason}",
                'created_at' => now(),
            ]);

            return $locked->fresh(['statusHistories', 'payments']) ?? $locked;
        });
    }

    /**
     * Audited manual stock adjustment (restock, damage, correction, return).
     */
    public function adjustStock(
        BranchInventory $inventory,
        int $delta,
        InventoryAdjustmentType $type,
        User $actor,
        string $reason,
    ): BranchInventory {
        return DB::transaction(function () use ($inventory, $delta, $type, $actor, $reason): BranchInventory {
            /** @var BranchInventory $locked */
            $locked = BranchInventory::query()->whereKey($inventory->id)->lockForUpdate()->firstOrFail();
            $before = $locked->quantity;
            $after = $before + $delta;

            if ($after < $locked->reserved_quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Stock cannot be reduced below currently reserved units ({$locked->reserved_quantity}).",
                ]);
            }

            $locked->update(['quantity' => $after]);

            InventoryAdjustment::query()->create([
                'branch_inventory_id' => $locked->id,
                'user_id' => $actor->id,
                'order_id' => null,
                'type' => $type,
                'quantity_change' => $delta,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $locked->fresh() ?? $locked;
        });
    }

    /**
     * Atomically transfer available stock between two branches for the same jersey variation.
     */
    public function transferStock(
        Branch $fromBranch,
        Branch $toBranch,
        JerseyVariation $variation,
        int $quantity,
        User $actor,
        string $reason = 'Inter-branch stock transfer',
    ): void {
        if ($fromBranch->id === $toBranch->id || $quantity <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'Transfer requires two distinct branches and a positive quantity.',
            ]);
        }

        DB::transaction(function () use ($fromBranch, $toBranch, $variation, $quantity, $actor, $reason): void {
            $source = BranchInventory::query()->firstOrCreate([
                'branch_id' => $fromBranch->id,
                'jersey_variation_id' => $variation->id,
            ]);
            $destination = BranchInventory::query()->firstOrCreate([
                'branch_id' => $toBranch->id,
                'jersey_variation_id' => $variation->id,
            ]);

            $ids = [$source->id, $destination->id];
            sort($ids);

            /** @var Collection<int, BranchInventory> $locked */
            $locked = BranchInventory::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            /** @var BranchInventory $lockedSource */
            $lockedSource = $locked->get($source->id);
            /** @var BranchInventory $lockedDest */
            $lockedDest = $locked->get($destination->id);

            if ($lockedSource->availableQuantity() < $quantity) {
                throw ValidationException::withMessages([
                    'quantity' => "Only {$lockedSource->availableQuantity()} unit(s) available to transfer from {$fromBranch->name}.",
                ]);
            }

            $srcBefore = $lockedSource->quantity;
            $destBefore = $lockedDest->quantity;

            $lockedSource->update(['quantity' => $srcBefore - $quantity]);
            $lockedDest->update(['quantity' => $destBefore + $quantity]);

            InventoryAdjustment::query()->create([
                'branch_inventory_id' => $lockedSource->id,
                'user_id' => $actor->id,
                'type' => InventoryAdjustmentType::Correction,
                'quantity_change' => -$quantity,
                'quantity_before' => $srcBefore,
                'quantity_after' => $srcBefore - $quantity,
                'reason' => "Transferred {$quantity} unit(s) to {$toBranch->name}: {$reason}",
                'created_at' => now(),
            ]);

            InventoryAdjustment::query()->create([
                'branch_inventory_id' => $lockedDest->id,
                'user_id' => $actor->id,
                'type' => InventoryAdjustmentType::Restock,
                'quantity_change' => $quantity,
                'quantity_before' => $destBefore,
                'quantity_after' => $destBefore + $quantity,
                'reason' => "Received {$quantity} unit(s) from {$fromBranch->name}: {$reason}",
                'created_at' => now(),
            ]);
        });
    }

    /**
     * Notify Super Admins, Jersey Store Managers, and the branch's assigned Branch Managers.
     */
    public function notifyAdminsOfAttentionOrder(Order $order, string $reason): void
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
            Notification::send($recipients, new OrderRequiresAttentionNotification($order, $reason));
        }
    }
}
