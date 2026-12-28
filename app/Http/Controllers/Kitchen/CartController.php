<?php

namespace App\Http\Controllers\Kitchen;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kitchen\AddCartItemRequest;
use App\Models\Branch;
use App\Models\Business;
use App\Models\CartItem;
use App\Models\MenuItem;
use App\Services\Orders\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function store(AddCartItemRequest $request): RedirectResponse
    {
        $business = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $branch = Branch::query()->whereKey($request->integer('branch_id'))->where('is_active', true)->firstOrFail();
        $menuItem = MenuItem::query()->whereKey($request->integer('menu_item_id'))->firstOrFail();

        $request->session()->put('kitchen_branch_id', $branch->id);

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: true);

        if ($cart !== null) {
            $this->cartService->addMenuItem(
                $cart,
                $menuItem,
                $branch,
                $request->integer('quantity', 1),
                $request->filled('notes') ? (string) $request->input('notes') : null,
            );
        }

        return back()->with('status', "{$menuItem->name} added to your cart.");
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:50'],
        ]);

        $business = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $branch = Branch::query()->whereKey($cartItem->cart->branch_id)->firstOrFail();

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false);

        if ($cart === null) {
            abort(403);
        }

        $this->cartService->updateQuantity($cart, $cartItem, (int) $validated['quantity']);

        return back();
    }

    public function destroy(Request $request, CartItem $cartItem): RedirectResponse
    {
        $business = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $branch = Branch::query()->whereKey($cartItem->cart->branch_id)->firstOrFail();

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false);

        if ($cart === null) {
            abort(403);
        }

        $this->cartService->removeItem($cart, $cartItem);

        return back();
    }
}
