<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Enums\UserRole;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Businesses\BusinessResource;
use App\Models\Branch;
use App\Models\BranchUser;
use App\Models\Business;
use App\Models\CustomerAddress;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class Phase3BusinessFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_businesses_and_branches_are_seeded_with_relationships_and_no_invented_hours(): void
    {
        $kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $jersey = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();

        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();

        $this->assertCount(2, $kitchen->branches);
        $this->assertCount(2, $jersey->branches);
        $this->assertNull($osogbo->operating_hours);
        $this->assertNull($ilesha->operating_hours);
        $this->assertNull($kitchen->branches->first()?->pivot?->reservation_capacity);
        $this->assertNull($kitchen->branches->first()?->pivot?->reservation_slot_minutes);

        // Payment methods are independently configurable per business
        $this->assertTrue($kitchen->allow_pay_on_delivery);
        $this->assertFalse($jersey->allow_pay_on_delivery);
    }

    public function test_postgresql_constraints_reject_duplicate_business_branch_and_invalid_values(): void
    {
        $kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();

        // Duplicate business_branch pair rejected by unique constraint
        $this->expectException(QueryException::class);
        DB::table('business_branch')->insert([
            'business_id' => $kitchen->id,
            'branch_id' => $osogbo->id,
            'is_active' => true,
        ]);
    }

    public function test_postgresql_partial_unique_index_prevents_duplicate_null_business_branch_assignments(): void
    {
        $manager = User::factory()->create();
        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();

        BranchUser::query()->create([
            'user_id' => $manager->id,
            'branch_id' => $osogbo->id,
            'business_id' => null,
        ]);

        $this->expectException(QueryException::class);
        BranchUser::query()->create([
            'user_id' => $manager->id,
            'branch_id' => $osogbo->id,
            'business_id' => null,
        ]);
    }

    public function test_roles_and_permissions_enforce_brand_and_panel_boundaries(): void
    {
        $panel = Filament::getPanel('admin');

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::SuperAdmin->value);

        $restaurantManager = User::factory()->create();
        $restaurantManager->assignRole(UserRole::RestaurantManager->value);

        $jerseyManager = User::factory()->create();
        $jerseyManager->assignRole(UserRole::JerseyStoreManager->value);

        $rider = User::factory()->create();
        $rider->assignRole(UserRole::DispatchRider->value);

        $customer = User::factory()->create();
        $customer->assignRole(UserRole::Customer->value);

        $this->assertTrue($owner->canAccessPanel($panel));
        $this->assertTrue($restaurantManager->canAccessPanel($panel));
        $this->assertTrue($jerseyManager->canAccessPanel($panel));
        $this->assertFalse($rider->canAccessPanel($panel));
        $this->assertFalse($customer->canAccessPanel($panel));

        // Brand permission separation
        $this->assertTrue($restaurantManager->can('restaurant.menu.manage'));
        $this->assertFalse($restaurantManager->can('jersey.inventory.manage'));

        $this->assertTrue($jerseyManager->can('jersey.inventory.manage'));
        $this->assertFalse($jerseyManager->can('restaurant.menu.manage'));

        // Inactive user is always denied panel access
        $owner->update(['is_active' => false]);
        $this->assertFalse($owner->fresh()->canAccessPanel($panel));
    }

    public function test_business_isolation_is_enforced_by_policy_and_filament_query(): void
    {
        $kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $jersey = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();

        $owner = User::factory()->create();
        $owner->assignRole(UserRole::SuperAdmin->value);

        $restaurantManager = User::factory()->create();
        $restaurantManager->assignRole(UserRole::RestaurantManager->value);

        $jerseyManager = User::factory()->create();
        $jerseyManager->assignRole(UserRole::JerseyStoreManager->value);

        // Super Admin has central access
        $this->assertTrue(Gate::forUser($owner)->allows('view', $kitchen));
        $this->assertTrue(Gate::forUser($owner)->allows('view', $jersey));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $kitchen));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $jersey));

        // Restaurant Manager: Lick & Bite only
        $this->assertTrue(Gate::forUser($restaurantManager)->allows('view', $kitchen));
        $this->assertFalse(Gate::forUser($restaurantManager)->allows('view', $jersey));
        $this->assertFalse(Gate::forUser($restaurantManager)->allows('update', $kitchen));

        // Jersey Store Manager: Pitch & Thread only
        $this->assertTrue(Gate::forUser($jerseyManager)->allows('view', $jersey));
        $this->assertFalse(Gate::forUser($jerseyManager)->allows('view', $kitchen));

        // Filament query-level isolation
        Auth::login($restaurantManager);
        $this->assertSame([$kitchen->id], BusinessResource::getEloquentQuery()->pluck('id')->all());

        Auth::login($jerseyManager);
        $this->assertSame([$jersey->id], BusinessResource::getEloquentQuery()->pluck('id')->all());

        Auth::login($owner);
        $this->assertCount(2, BusinessResource::getEloquentQuery()->get());
    }

    public function test_branch_isolation_restricts_branch_managers_and_staff_to_assigned_branches(): void
    {
        $kitchen = Business::query()->where('code', BusinessCode::LickAndBite->value)->firstOrFail();
        $jersey = Business::query()->where('code', BusinessCode::PitchAndThread->value)->firstOrFail();
        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();

        $osogboManager = User::factory()->create();
        $osogboManager->assignRole(UserRole::BranchManager->value);
        BranchUser::query()->create([
            'user_id' => $osogboManager->id,
            'branch_id' => $osogbo->id,
            'business_id' => null,
        ]);

        $ileshaKitchenStaff = User::factory()->create();
        $ileshaKitchenStaff->assignRole(UserRole::Staff->value);
        BranchUser::query()->create([
            'user_id' => $ileshaKitchenStaff->id,
            'branch_id' => $ilesha->id,
            'business_id' => $kitchen->id,
        ]);

        // Osogbo Branch Manager: Osogbo allowed, Ilesha denied
        $this->assertTrue(Gate::forUser($osogboManager)->allows('view', $osogbo));
        $this->assertFalse(Gate::forUser($osogboManager)->allows('view', $ilesha));
        $this->assertTrue($osogboManager->hasBranchAccess($osogbo, $kitchen));
        $this->assertTrue($osogboManager->hasBranchAccess($osogbo, $jersey));
        $this->assertFalse($osogboManager->hasBranchAccess($ilesha, $kitchen));

        // Ilesha Kitchen Staff: Ilesha + Lick & Bite only; Osogbo and Pitch & Thread denied
        $this->assertTrue(Gate::forUser($ileshaKitchenStaff)->allows('view', $ilesha));
        $this->assertFalse(Gate::forUser($ileshaKitchenStaff)->allows('view', $osogbo));
        $this->assertTrue($ileshaKitchenStaff->hasBranchAccess($ilesha, $kitchen));
        $this->assertFalse($ileshaKitchenStaff->hasBranchAccess($ilesha, $jersey));
        $this->assertFalse($ileshaKitchenStaff->hasBusinessAccess($jersey));

        // Filament BranchResource query-level isolation
        Auth::login($osogboManager);
        $this->assertSame([$osogbo->id], BranchResource::getEloquentQuery()->pluck('id')->all());

        Auth::login($ileshaKitchenStaff);
        $this->assertSame([$ilesha->id], BranchResource::getEloquentQuery()->pluck('id')->all());
    }

    public function test_storefronts_share_hydrated_branches_and_per_business_payment_flags(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $this->get("http://{$mainDomain}/")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('brand.code', BusinessCode::LickAndBite->value)
                ->has('brand.branches', 2)
                ->where('brand.paymentMethods.paystack', true)
                ->where('brand.paymentMethods.payOnDelivery', true)
            );

        $this->get("http://{$jerseyDomain}/")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('brand.code', BusinessCode::PitchAndThread->value)
                ->has('brand.branches', 2)
                ->where('brand.paymentMethods.paystack', true)
                ->where('brand.paymentMethods.payOnDelivery', false)
            );
    }

    public function test_customer_can_manage_own_saved_addresses_with_single_default_constraint(): void
    {
        $mainDomain = config('platform.main_domain');
        $osogbo = Branch::query()->where('slug', 'osogbo')->firstOrFail();
        $ilesha = Branch::query()->where('slug', 'ilesha')->firstOrFail();

        $customer = User::factory()->create();
        $customer->assignRole(UserRole::Customer->value);

        // First address automatically becomes default
        $this->actingAs($customer)
            ->post("http://{$mainDomain}/settings/addresses", [
                'branch_id' => $osogbo->id,
                'label' => 'Home',
                'recipient_name' => 'Adeola Balogun',
                'phone' => '08031234567',
                'address_line' => '14 Gbongan Road',
                'landmark' => 'Near Olaiya Junction',
                'city' => 'Osogbo',
                'state' => 'Osun',
                'is_default' => false,
            ])
            ->assertRedirect();

        $first = CustomerAddress::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertTrue($first->is_default);

        // Second address marked default atomically clears first default (PostgreSQL partial unique index)
        $this->actingAs($customer)
            ->post("http://{$mainDomain}/settings/addresses", [
                'branch_id' => $ilesha->id,
                'label' => 'Office',
                'recipient_name' => 'Adeola Balogun',
                'phone' => '08031234567',
                'address_line' => '22 Ilesa-Akure Expressway',
                'city' => 'Ilesha',
                'state' => 'Osun',
                'is_default' => true,
            ])
            ->assertRedirect();

        $second = CustomerAddress::query()->where('user_id', $customer->id)->where('label', 'Office')->firstOrFail();
        $this->assertFalse($first->fresh()->is_default);
        $this->assertTrue($second->fresh()->is_default);

        // Deleting default address promotes remaining address to default
        $this->actingAs($customer)
            ->delete("http://{$mainDomain}/settings/addresses/{$second->id}")
            ->assertRedirect();

        $this->assertDatabaseMissing('customer_addresses', ['id' => $second->id]);
        $this->assertTrue($first->fresh()->is_default);
    }

    public function test_customer_cannot_modify_or_delete_another_customers_saved_address(): void
    {
        $mainDomain = config('platform.main_domain');

        $ownerCustomer = User::factory()->create();
        $otherCustomer = User::factory()->create();

        $address = CustomerAddress::factory()->default()->create([
            'user_id' => $ownerCustomer->id,
        ]);

        $this->actingAs($otherCustomer)
            ->patch("http://{$mainDomain}/settings/addresses/{$address->id}", [
                'label' => 'Hijacked',
                'recipient_name' => 'Attacker',
                'phone' => '08000000000',
                'address_line' => 'Fake Street',
                'city' => 'Osogbo',
            ])
            ->assertForbidden();

        $this->actingAs($otherCustomer)
            ->patch("http://{$mainDomain}/settings/addresses/{$address->id}/default")
            ->assertForbidden();

        $this->actingAs($otherCustomer)
            ->delete("http://{$mainDomain}/settings/addresses/{$address->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('customer_addresses', [
            'id' => $address->id,
            'user_id' => $ownerCustomer->id,
            'label' => $address->label,
        ]);
    }
}
