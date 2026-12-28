<?php

namespace Database\Seeders;

use App\Enums\BusinessCode;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\BusinessBranch;
use App\Models\CustomerAddress;
use App\Models\DeliveryZone;
use App\Models\MenuItem;
use App\Models\RestaurantCategory;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Local development / demo testing seeder only.
 * Not executed by default in DatabaseSeeder — run explicitly via:
 * php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            BusinessAndBranchSeeder::class,
        ]);

        $kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();

        // 1. Demo Super Admin (Owner)
        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@lickandbite.test'],
            [
                'name' => 'Business Owner (Demo Admin)',
                'phone' => '08030000001',
                'password' => Hash::make('Password123!'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );
        $admin->syncRoles([UserRole::SuperAdmin->value]);

        // 2. Demo Osogbo Branch Manager
        $osogboManager = User::query()->updateOrCreate(
            ['email' => 'osogbo@lickandbite.test'],
            [
                'name' => 'Osogbo Branch Manager',
                'phone' => '08030000002',
                'password' => Hash::make('Password123!'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );
        $osogboManager->syncRoles([UserRole::BranchManager->value]);
        BranchUser::query()->firstOrCreate([
            'user_id' => $osogboManager->id,
            'branch_id' => $osogbo->id,
            'business_id' => null,
        ]);

        // 3. Demo Customer with a Saved Osogbo Address
        $customer = User::query()->updateOrCreate(
            ['email' => 'customer@lickandbite.test'],
            [
                'name' => 'Demo Customer',
                'phone' => '08030000003',
                'password' => Hash::make('Password123!'),
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );
        $customer->syncRoles([UserRole::Customer->value]);

        if (! $customer->addresses()->exists()) {
            CustomerAddress::query()->create([
                'user_id' => $customer->id,
                'branch_id' => $osogbo->id,
                'label' => 'Home',
                'recipient_name' => $customer->name,
                'phone' => '08030000003',
                'address_line' => '15 Gbongan-Ibadan Road',
                'landmark' => 'Near Olaiya Junction',
                'city' => 'Osogbo',
                'state' => 'Osun',
                'is_default' => true,
            ]);
        }

        // 4. Sample Shared Restaurant Categories & Menu Items
        $rice = RestaurantCategory::query()->updateOrCreate(
            ['slug' => 'rice-dishes'],
            [
                'business_id' => $kitchen->id,
                'name' => 'Rice Dishes',
                'description' => 'Freshly prepared Nigerian party jollof, fried rice, and ofada specials.',
                'sort_order' => 1,
                'is_active' => true,
            ]
        );

        $grills = RestaurantCategory::query()->updateOrCreate(
            ['slug' => 'grills-and-proteins'],
            [
                'business_id' => $kitchen->id,
                'name' => 'Grills & Proteins',
                'description' => 'Flame-grilled chicken, turkey, suya, and peppered meats.',
                'sort_order' => 2,
                'is_active' => true,
            ]
        );

        $drinks = RestaurantCategory::query()->updateOrCreate(
            ['slug' => 'drinks-and-sides'],
            [
                'business_id' => $kitchen->id,
                'name' => 'Drinks & Sides',
                'description' => 'Chilled zobo, Chapman, soft drinks, and dodo sides.',
                'sort_order' => 3,
                'is_active' => true,
            ]
        );

        $menuItems = [
            ['category_id' => $rice->id, 'slug' => 'smoky-jollof-rice-chicken', 'name' => 'Smoky Jollof Rice & Grilled Chicken', 'description' => 'Signature smoky party jollof served with spicy grilled chicken and plantain.', 'price' => 4500.00, 'is_featured' => true, 'prep_time_minutes' => 20, 'sort_order' => 1],
            ['category_id' => $rice->id, 'slug' => 'special-fried-rice-turkey', 'name' => 'Special Fried Rice & Peppered Turkey', 'description' => 'Rich vegetable fried rice paired with tender peppered turkey.', 'price' => 5500.00, 'is_featured' => true, 'prep_time_minutes' => 25, 'sort_order' => 2],
            ['category_id' => $rice->id, 'slug' => 'ofada-rice-ayamase', 'name' => 'Ofada Rice & Ayamase Sauce', 'description' => 'Local ofada rice served with assorted meat ayamase sauce and boiled egg.', 'price' => 4800.00, 'is_featured' => false, 'prep_time_minutes' => 20, 'sort_order' => 3],
            ['category_id' => $grills->id, 'slug' => 'bbq-grilled-chicken-platter', 'name' => 'BBQ Grilled Chicken Platter', 'description' => 'Half flame-grilled chicken brushed in house glaze with spicy coleslaw.', 'price' => 6500.00, 'is_featured' => true, 'prep_time_minutes' => 25, 'sort_order' => 4],
            ['category_id' => $grills->id, 'slug' => 'peppered-beef-portion', 'name' => 'Peppered Beef Portion', 'description' => 'Tender beef cubes tossed in rich ata-din-din pepper sauce.', 'price' => 3000.00, 'is_featured' => false, 'prep_time_minutes' => 15, 'sort_order' => 5],
            ['category_id' => $drinks->id, 'slug' => 'chilled-house-chapman', 'name' => 'Chilled House Chapman', 'description' => 'Refreshing citrus-infused Nigerian Chapman served ice cold.', 'price' => 1500.00, 'is_featured' => false, 'prep_time_minutes' => 5, 'sort_order' => 6],
        ];

        foreach ($menuItems as $item) {
            MenuItem::query()->updateOrCreate(
                ['slug' => $item['slug']],
                [...$item, 'is_available' => true]
            );
        }

        // 5. Sample Delivery Zones for Osogbo & Ilesha
        foreach ([$osogbo, $ilesha] as $branch) {
            DeliveryZone::query()->updateOrCreate(
                ['branch_id' => $branch->id, 'name' => "Zone A — Central {$branch->name}"],
                ['description' => "Core town areas around {$branch->name} branch.", 'delivery_fee' => 1000.00, 'estimated_minutes' => 30, 'is_active' => true]
            );
            DeliveryZone::query()->updateOrCreate(
                ['branch_id' => $branch->id, 'name' => "Zone B — Outer {$branch->name}"],
                ['description' => "Extended suburbs of {$branch->name}.", 'delivery_fee' => 1800.00, 'estimated_minutes' => 45, 'is_active' => true]
            );
        }

        // 6. Demo Reservation Schedule (Osogbo only — Ilesha left unconfigured to demonstrate Filament config)
        $demoHours = [];
        foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $day) {
            $demoHours[$day] = ['open' => '09:00', 'close' => '21:00'];
        }
        $osogbo->update(['operating_hours' => $demoHours]);
        BusinessBranch::query()
            ->where('business_id', $kitchen->id)
            ->where('branch_id', $osogbo->id)
            ->update([
                'reservation_capacity' => 24,
                'reservation_slot_minutes' => 30,
            ]);
    }
}
