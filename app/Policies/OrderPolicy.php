<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->can('restaurant.orders.view')
            || $user->can('jersey.orders.view');
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        // Customers may view ONLY their own orders
        if ($order->user_id !== null && $order->user_id === $user->id) {
            return true;
        }

        $permission = $order->business?->code === BusinessCode::PitchAndThread
            ? 'jersey.orders.view'
            : 'restaurant.orders.view';

        return $user->can($permission) && $user->hasBranchAccess($order->branch_id, $order->business_id);
    }

    public function update(User $user, Order $order): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        $permission = $order->business?->code === BusinessCode::PitchAndThread
            ? 'jersey.orders.manage'
            : 'restaurant.orders.manage';

        return $user->can($permission) && $user->hasBranchAccess($order->branch_id, $order->business_id);
    }

    public function delete(User $user, Order $order): bool
    {
        return false;
    }
}
