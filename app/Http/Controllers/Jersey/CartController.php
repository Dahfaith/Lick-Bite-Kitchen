<?php

namespace App\Http\Controllers\Jersey;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Jersey\AddJerseyCartItemRequest;
use App\Models\Branch;
use App\Models\Business;
use App\Models\CartItem;
use App\Models\JerseyVariation;
use App\Services\Orders\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function store(AddJerseyCartItemRequest $request): RedirectResponse
    {
        $business = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $branch = Branch::query()->whereKey($request->integer('branch_id'))->where('is_active', true)->firstOrFail();
        $variation = JerseyVariation::query()->with('product')->whereKey($request->integer('jersey_variation_id'))->firstOrFail();

        $request->session()->put('jersey_branch_id', $branch->id);

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: true);

        if ($cart !== null) {
            $this->cartService->addJerseyVariation(
                $cart,
                $variation,
                $branch,
                $request->integer('quantity', 1),
            );
        }

        return back()->with('status', 'Jersey added to your bag.');
    }

    public function update(Request $request, CartItem $cartItem): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:20'],
        ]);

        $business = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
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
        $business = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $branch = Branch::query()->whereKey($cartItem->cart->branch_id)->firstOrFail();

        $cart = $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false);

        if ($cart === null) {
            abort(403);
        }

        $this->cartService->removeItem($cart, $cartItem);

        return back();
    }
}
