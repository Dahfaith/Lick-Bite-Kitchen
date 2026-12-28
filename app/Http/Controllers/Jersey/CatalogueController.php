<?php

namespace App\Http\Controllers\Jersey;

use App\Enums\BusinessCode;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\Business;
use App\Models\JerseyCategory;
use App\Models\JerseyProduct;
use App\Models\JerseyVariation;
use App\Services\Orders\CartService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogueController extends Controller
{
    public function __construct(private readonly CartService $cartService) {}

    public function home(Request $request): Response
    {
        $business = $this->resolveJerseyBusiness($request);
        $branch = $this->resolveBranch($request, $business);

        $categories = $business
            ? JerseyCategory::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description', 'image_path'])
            : collect();

        $featuredProducts = ($business && $branch)
            ? JerseyProduct::query()
                ->whereHas('category', fn ($q) => $q->where('business_id', $business->id)->where('is_active', true))
                ->where('is_active', true)
                ->where('is_featured', true)
                ->with(['images', 'variations' => fn ($q) => $q->where('is_active', true)->with(['branchInventories' => fn ($bi) => $bi->where('branch_id', $branch->id)])])
                ->latest('id')
                ->limit(6)
                ->get()
                ->map(fn (JerseyProduct $p): array => $this->formatProductCard($p, $branch))
                ->values()
                ->all()
            : [];

        $cart = ($business && $branch)
            ? $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false)
            : null;

        return Inertia::render('jersey/home', [
            'selectedBranch' => $branch?->only(['id', 'name', 'slug', 'city']),
            'categories' => $categories,
            'featuredProducts' => $featuredProducts,
            'cart' => $branch ? $this->cartService->jerseySummary($cart, $branch) : null,
        ]);
    }

    public function index(Request $request): Response
    {
        $business = $this->resolveJerseyBusiness($request);
        $branch = $this->resolveBranch($request, $business);

        $categories = $business
            ? JerseyCategory::query()
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug', 'description'])
            : collect();

        $products = ($business && $branch)
            ? JerseyProduct::query()
                ->whereHas('category', fn ($q) => $q->where('business_id', $business->id)->where('is_active', true))
                ->where('is_active', true)
                ->with(['images', 'variations' => fn ($q) => $q->where('is_active', true)->with(['branchInventories' => fn ($bi) => $bi->where('branch_id', $branch->id)])])
                ->orderByDesc('is_featured')
                ->orderBy('name')
                ->get()
                ->map(fn (JerseyProduct $p): array => $this->formatProductCard($p, $branch))
                ->values()
                ->all()
            : [];

        $cart = ($business && $branch)
            ? $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false)
            : null;

        return Inertia::render('jersey/shop', [
            'selectedBranch' => $branch?->only(['id', 'name', 'slug', 'city']),
            'categories' => $categories,
            'products' => $products,
            'cart' => $branch ? $this->cartService->jerseySummary($cart, $branch) : null,
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $business = $this->resolveJerseyBusiness($request);
        $branch = $this->resolveBranch($request, $business);

        $product = JerseyProduct::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'category:id,name,slug',
                'images',
                'variations' => fn ($q) => $q->where('is_active', true)->with('branchInventories.branch:id,name,slug'),
            ])
            ->firstOrFail();

        $cart = ($business && $branch)
            ? $this->cartService->resolve($business, $branch, $request->user(), $this->cartService->sessionCartToken($request), createIfMissing: false)
            : null;

        $variations = $product->variations->map(function (JerseyVariation $variation) use ($branch): array {
            $branchInv = $branch !== null
                ? $variation->branchInventories->firstWhere('branch_id', $branch->id)
                : null;
            $available = $branchInv instanceof BranchInventory ? $branchInv->availableQuantity() : 0;

            return [
                'id' => $variation->id,
                'sku' => $variation->sku,
                'size' => $variation->size,
                'edition' => $variation->edition,
                'color' => $variation->color,
                'label' => $variation->displayLabel(),
                'price' => $variation->effectivePrice(),
                'available_stock' => $available,
                'low_stock' => $branchInv instanceof BranchInventory && $available > 0 && $available <= $branchInv->low_stock_threshold,
            ];
        })->values()->all();

        return Inertia::render('jersey/product', [
            'selectedBranch' => $branch?->only(['id', 'name', 'slug', 'city']),
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'team_or_club' => $product->team_or_club,
                'season' => $product->season,
                'description' => $product->description,
                'base_price' => (float) $product->base_price,
                'category' => $product->category?->only(['id', 'name', 'slug']),
                'images' => $product->images->map(fn ($img): array => [
                    'id' => $img->id,
                    'image_path' => $img->image_path,
                    'alt_text' => $img->alt_text ?? $product->name,
                    'is_primary' => $img->is_primary,
                ])->values()->all(),
                'variations' => $variations,
            ],
            'cart' => $branch ? $this->cartService->jerseySummary($cart, $branch) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProductCard(JerseyProduct $product, Branch $branch): array
    {
        $totalBranchStock = 0;
        $inStockSizes = [];

        foreach ($product->variations as $variation) {
            $inv = $variation->branchInventories->firstWhere('branch_id', $branch->id);
            $available = $inv instanceof BranchInventory ? $inv->availableQuantity() : 0;
            $totalBranchStock += $available;
            if ($available > 0) {
                $inStockSizes[] = $variation->size;
            }
        }

        return [
            'id' => $product->id,
            'category_id' => $product->category_id,
            'name' => $product->name,
            'slug' => $product->slug,
            'team_or_club' => $product->team_or_club,
            'season' => $product->season,
            'base_price' => (float) $product->base_price,
            'is_featured' => $product->is_featured,
            'primary_image' => $product->images->first()?->image_path,
            'available_stock' => $totalBranchStock,
            'available_sizes' => array_values(array_unique($inStockSizes)),
        ];
    }

    private function resolveJerseyBusiness(Request $request): ?Business
    {
        /** @var Business|null $business */
        $business = $request->attributes->get('business');

        return $business ?? Business::query()->where('code', BusinessCode::PitchAndThread->value)->first();
    }

    private function resolveBranch(Request $request, ?Business $business): ?Branch
    {
        if ($business === null) {
            return null;
        }

        $branchSlugOrId = $request->query('branch', $request->session()->get('jersey_branch_id'));

        $branches = $business->branches()
            ->where('branches.is_active', true)
            ->wherePivot('is_active', true)
            ->orderBy('branches.name')
            ->get();

        $selected = $branches->first(fn (Branch $b): bool => (string) $b->id === (string) $branchSlugOrId || $b->slug === (string) $branchSlugOrId)
            ?? $branches->first();

        if ($selected !== null) {
            $request->session()->put('jersey_branch_id', $selected->id);
        }

        return $selected;
    }
}
