<?php

namespace App\Services\Restaurant;

use App\Models\Branch;
use App\Models\BranchMenuItemOverride;
use App\Models\MenuItem;
use Illuminate\Support\Collection;

class MenuAvailabilityService
{
    /**
     * Determine effective availability of a menu item at a specific branch.
     * Global unavailability always takes precedence; otherwise an active (non-expired)
     * branch override determines availability.
     */
    public function isAvailableAtBranch(MenuItem $item, Branch $branch): bool
    {
        if (! $item->is_available) {
            return false;
        }

        $override = $item->relationLoaded('branchOverrides')
            ? $item->branchOverrides->firstWhere('branch_id', $branch->id)
            : BranchMenuItemOverride::query()
                ->where('branch_id', $branch->id)
                ->where('menu_item_id', $item->id)
                ->first();

        if (! $override instanceof BranchMenuItemOverride || ! $override->isActiveOverride()) {
            return true;
        }

        return (bool) $override->is_available;
    }

    /**
     * Return the active branch-specific unavailability reason, if any.
     */
    public function unavailabilityReason(MenuItem $item, Branch $branch): ?string
    {
        if (! $item->is_available) {
            return 'Currently unavailable';
        }

        $override = $item->relationLoaded('branchOverrides')
            ? $item->branchOverrides->firstWhere('branch_id', $branch->id)
            : BranchMenuItemOverride::query()
                ->where('branch_id', $branch->id)
                ->where('menu_item_id', $item->id)
                ->first();

        if ($override instanceof BranchMenuItemOverride && $override->isActiveOverride() && ! $override->is_available) {
            return $override->reason ?? "Temporarily unavailable at {$branch->name}";
        }

        return null;
    }

    /**
     * Map a collection of MenuItem models to storefront-ready arrays for a branch.
     *
     * @param  Collection<int, MenuItem>  $items
     * @return list<array<string, mixed>>
     */
    public function formatForBranch(Collection $items, Branch $branch): array
    {
        return array_values($items->map(function (MenuItem $item) use ($branch): array {
            $available = $this->isAvailableAtBranch($item, $branch);

            return [
                'id' => $item->id,
                'category_id' => $item->category_id,
                'name' => $item->name,
                'slug' => $item->slug,
                'description' => $item->description,
                'price' => (float) $item->price,
                'image_path' => $item->image_path,
                'is_featured' => (bool) $item->is_featured,
                'prep_time_minutes' => $item->prep_time_minutes,
                'is_available' => $available,
                'unavailability_reason' => $available ? null : $this->unavailabilityReason($item, $branch),
            ];
        })->all());
    }
}
