<?php

namespace App\Http\Controllers\Kitchen;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Business;
use App\Models\MenuItem;
use App\Models\RestaurantCategory;
use App\Services\Orders\CartService;
use App\Services\Restaurant\MenuAvailabilityService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MenuController extends Controller
{
    public function __construct(
        private readonly MenuAvailabilityService $availabilityService,
        private readonly CartService $cartService,
    ) {}

    public function home(Request $request): Response
    {
        $business = $this->resolveKitchenBusiness($request);
        $branch = $this->resolveBranch($request, $business);

        $categories = $business
            ? RestaurantCategory::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description', 'image_path'])
            : collect();

        $featuredItems = ($business && $branch)
            ? $this->availabilityService->formatForBranch(
                MenuItem::query()
                    ->whereHas('category', fn ($q) => $q->where('business_id', $business->id)->where('is_active', true))
                    ->where('is_featured', true)
                    ->with(['branchOverrides' => fn ($q) => $q->where('branch_id', $branch->id)])
                    ->orderBy('sort_order')
                    ->limit(6)
                    ->get(),
                $branch,
            )
            : [];

        $cart = ($business && $branch)
            ? $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false)
            : null;

        return Inertia::render('kitchen/home', [
            'selectedBranch' => $branch?->only(['id', 'name', 'slug', 'city']),
            'categories' => $categories,
            'featuredItems' => $featuredItems,
            'cart' => $branch ? $this->cartService->summary($cart, $branch) : null,
        ]);
    }

    public function index(Request $request): Response
    {
        $business = $this->resolveKitchenBusiness($request);
        $branch = $this->resolveBranch($request, $business);

        $categories = $business
            ? RestaurantCategory::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description', 'image_path'])
            : collect();

        $items = ($business && $branch)
            ? $this->availabilityService->formatForBranch(
                MenuItem::query()
                    ->whereHas('category', fn ($q) => $q->where('business_id', $business->id)->where('is_active', true))
                    ->with(['branchOverrides' => fn ($q) => $q->where('branch_id', $branch->id)])
                    ->orderBy('sort_order')
                    ->orderBy('name')
                    ->get(),
                $branch,
            )
            : [];

        $cart = ($business && $branch)
            ? $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false)
            : null;

        return Inertia::render('kitchen/menu', [
            'selectedBranch' => $branch?->only(['id', 'name', 'slug', 'city']),
            'categories' => $categories,
            'items' => $items,
            'cart' => $branch ? $this->cartService->summary($cart, $branch) : null,
        ]);
    }

    private function resolveKitchenBusiness(Request $request): ?Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('business');

        return $business ?? Business::query()->where('code', BusinessCode::LickAndBite->value)->first();
    }

    private function resolveBranch(Request $request, ?Business $business): ?Branch
    {
        if ($business === null) {
            return null;
        }

        $branchSlugOrId = $request->query('branch', $request->session()->get('kitchen_branch_id'));

        $branches = $business->branches()
            ->where('branches.is_active', true)
            ->wherePivot('is_active', true)
            ->orderBy('branches.name')
            ->get();

        $selected = $branches->first(fn (Branch $b): bool => (string) $b->id === (string) $branchSlugOrId || $b->slug === (string) $branchSlugOrId)
            ?? $branches->first();

        if ($selected !== null) {
            $request->session()->put('kitchen_branch_id', $selected->id);
        }

        return $selected;
    }
}
