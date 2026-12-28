<?php

namespace App\Services\Orders;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Business;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\JerseyVariation;
use App\Models\MenuItem;
use App\Models\User;
use App\Services\Restaurant\MenuAvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CartService
{
    public function __construct(private readonly MenuAvailabilityService $availabilityService) {}

    /**
     * Resolve or create a stable guest cart token stored in the session so it survives session ID rotation.
     */
    public function sessionCartToken(Request $request): string
    {
        $token = $request->session()->get('cart_token');

        if (! is_string($token) || $token === '') {
            $token = Str::random(40);
            $request->session()->put('cart_token', $token);
        }

        return $token;
    }

    /**
     * Resolve or create a cart strictly isolated by (business_id, branch_id, user_id OR session_id).
     */
    public function resolve(Business $business, Branch $branch, ?User $user, string $sessionId, bool $createIfMissing = true): ?Cart
    {
        $query = Cart::query()
            ->where('business_id', $business->id)
            ->where('branch_id', $branch->id);

        if ($user !== null) {
            $cart = (clone $query)->where('user_id', $user->id)->first();
        } else {
            $cart = (clone $query)->whereNull('user_id')->where('session_id', $sessionId)->first();
        }

        if ($cart === null && $createIfMissing) {
            $cart = Cart::query()->create([
                'business_id' => $business->id,
                'branch_id' => $branch->id,
                'user_id' => $user?->id,
                'session_id' => $user === null ? $sessionId : null,
                'expires_at' => now()->addDays(7),
            ]);
        }

        return $cart;
    }

    public function addMenuItem(Cart $cart, MenuItem $item, Branch $branch, int $quantity = 1, ?string $notes = null): CartItem
    {
        if (! $this->availabilityService->isAvailableAtBranch($item, $branch)) {
            $reason = $this->availabilityService->unavailabilityReason($item, $branch) ?? 'This menu item is currently unavailable.';

            throw ValidationException::withMessages([
                'menu_item_id' => $reason,
            ]);
        }

        return DB::transaction(function () use ($cart, $item, $quantity, $notes): CartItem {
            $existing = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('itemable_type', MenuItem::class)
                ->where('itemable_id', $item->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->update([
                    'quantity' => $existing->quantity + $quantity,
                    'unit_price_snapshot' => $item->price,
                    'notes' => $notes ?? $existing->notes,
                ]);

                return $existing->fresh() ?? $existing;
            }

            return CartItem::query()->create([
                'cart_id' => $cart->id,
                'itemable_type' => MenuItem::class,
                'itemable_id' => $item->id,
                'quantity' => $quantity,
                'unit_price_snapshot' => $item->price,
                'notes' => $notes,
            ]);
        });
    }

    public function addJerseyVariation(Cart $cart, JerseyVariation $variation, Branch $branch, int $quantity = 1): CartItem
    {
        $variation->loadMissing('product');

        if (! $variation->is_active || $variation->product === null || ! $variation->product->is_active) {
            throw ValidationException::withMessages([
                'jersey_variation_id' => 'This jersey variation is no longer available.',
            ]);
        }

        $inventory = BranchInventory::query()
            ->where('branch_id', $branch->id)
            ->where('jersey_variation_id', $variation->id)
            ->first();

        $available = $inventory instanceof BranchInventory ? $inventory->availableQuantity() : 0;

        return DB::transaction(function () use ($cart, $variation, $branch, $quantity, $available): CartItem {
            $existing = CartItem::query()
                ->where('cart_id', $cart->id)
                ->where('itemable_type', JerseyVariation::class)
                ->where('itemable_id', $variation->id)
                ->lockForUpdate()
                ->first();

            $newQty = ($existing !== null ? $existing->quantity : 0) + $quantity;

            if ($newQty > $available) {
                throw ValidationException::withMessages([
                    'quantity' => $available > 0
                        ? "Only {$available} unit(s) available in {$branch->name}."
                        : "Out of stock in {$branch->name}.",
                ]);
            }

            if ($existing !== null) {
                $existing->update([
                    'quantity' => $newQty,
                    'unit_price_snapshot' => $variation->effectivePrice(),
                ]);

                return $existing->fresh() ?? $existing;
            }

            return CartItem::query()->create([
                'cart_id' => $cart->id,
                'itemable_type' => JerseyVariation::class,
                'itemable_id' => $variation->id,
                'quantity' => $quantity,
                'unit_price_snapshot' => $variation->effectivePrice(),
            ]);
        });
    }

    /**
     * Format jersey cart items and live subtotal for PITCH & THREAD storefront.
     *
     * @return array{id: int|null, branch_id: int, item_count: int, subtotal: float, items: list<array<string, mixed>>}
     */
    public function jerseySummary(?Cart $cart, Branch $branch): array
    {
        if ($cart === null) {
            return [
                'id' => null,
                'branch_id' => $branch->id,
                'item_count' => 0,
                'subtotal' => 0.0,
                'items' => [],
            ];
        }

        $cart->load('items.itemable');
        $subtotal = 0.0;
        $itemCount = 0;
        $formatted = [];

        foreach ($cart->items as $cartItem) {
            $variation = $cartItem->itemable;
            if (! $variation instanceof JerseyVariation) {
                continue;
            }

            $variation->loadMissing('product.images');
            $inventory = BranchInventory::query()
                ->where('branch_id', $branch->id)
                ->where('jersey_variation_id', $variation->id)
                ->first();

            $available = $inventory instanceof BranchInventory ? $inventory->availableQuantity() : 0;
            $unitPrice = $variation->effectivePrice();
            $lineTotal = round($unitPrice * $cartItem->quantity, 2);
            $subtotal += $lineTotal;
            $itemCount += $cartItem->quantity;

            $formatted[] = [
                'id' => $cartItem->id,
                'jersey_variation_id' => $variation->id,
                'sku' => $variation->sku,
                'name' => $variation->product !== null ? $variation->product->name : 'Jersey',
                'variation_label' => $variation->displayLabel(),
                'image_path' => $variation->product?->images->first()?->image_path,
                'quantity' => $cartItem->quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'available_stock' => $available,
            ];
        }

        return [
            'id' => $cart->id,
            'branch_id' => $branch->id,
            'item_count' => $itemCount,
            'subtotal' => round($subtotal, 2),
            'items' => $formatted,
        ];
    }

    public function updateQuantity(Cart $cart, CartItem $cartItem, int $quantity): void
    {
        if ($cartItem->cart_id !== $cart->id) {
            abort(403);
        }

        if ($quantity <= 0) {
            $cartItem->delete();

            return;
        }

        $cartItem->update(['quantity' => $quantity]);
    }

    public function removeItem(Cart $cart, CartItem $cartItem): void
    {
        if ($cartItem->cart_id !== $cart->id) {
            abort(403);
        }

        $cartItem->delete();
    }

    public function clear(Cart $cart): void
    {
        $cart->items()->delete();
    }

    /**
     * Format cart items and live subtotal for Inertia frontend consumption.
     *
     * @return array{id: int|null, branch_id: int, item_count: int, subtotal: float, items: list<array<string, mixed>>}
     */
    public function summary(?Cart $cart, Branch $branch): array
    {
        if ($cart === null) {
            return [
                'id' => null,
                'branch_id' => $branch->id,
                'item_count' => 0,
                'subtotal' => 0.0,
                'items' => [],
            ];
        }

        $cart->load('items.itemable');
        $subtotal = 0.0;
        $itemCount = 0;
        $formatted = [];

        foreach ($cart->items as $cartItem) {
            $itemable = $cartItem->itemable;
            if (! $itemable instanceof MenuItem) {
                continue;
            }

            $unitPrice = (float) $itemable->price;
            $lineTotal = round($unitPrice * $cartItem->quantity, 2);
            $subtotal += $lineTotal;
            $itemCount += $cartItem->quantity;

            $formatted[] = [
                'id' => $cartItem->id,
                'menu_item_id' => $itemable->id,
                'name' => $itemable->name,
                'image_path' => $itemable->image_path,
                'quantity' => $cartItem->quantity,
                'unit_price' => $unitPrice,
                'line_total' => $lineTotal,
                'notes' => $cartItem->notes,
                'is_available' => $this->availabilityService->isAvailableAtBranch($itemable, $branch),
            ];
        }

        return [
            'id' => $cart->id,
            'branch_id' => $branch->id,
            'item_count' => $itemCount,
            'subtotal' => round($subtotal, 2),
            'items' => $formatted,
        ];
    }
}
