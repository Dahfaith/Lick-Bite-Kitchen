<?php

namespace Tests\Feature;

use App\Enums\BusinessCode;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase2FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_main_domain_serves_lick_and_bite_kitchen_storefront(): void
    {
        $mainDomain = config('platform.main_domain');

        $response = $this->get("http://{$mainDomain}/");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('kitchen/home')
            ->where('brand.code', BusinessCode::LickAndBite->value)
            ->where('brand.theme', 'kitchen')
        );
    }

    public function test_jersey_subdomain_serves_pitch_and_thread_storefront(): void
    {
        $jerseyDomain = config('platform.jersey_domain');

        $response = $this->get("http://{$jerseyDomain}/");

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('jersey/home')
            ->where('brand.code', BusinessCode::PitchAndThread->value)
            ->where('brand.theme', 'jersey')
        );
    }

    public function test_rider_portal_is_scoped_to_main_domain(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $this->get("http://{$mainDomain}/rider")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('rider/home'));

        $this->get("http://{$jerseyDomain}/rider")
            ->assertNotFound();
    }

    public function test_filament_admin_login_is_scoped_to_main_domain(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $this->get("http://{$mainDomain}/admin/login")->assertOk();
        $this->get("http://{$jerseyDomain}/admin/login")->assertNotFound();
    }

    public function test_authenticated_user_session_is_recognized_across_both_storefronts(): void
    {
        $mainDomain = config('platform.main_domain');
        $jerseyDomain = config('platform.jersey_domain');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get("http://{$mainDomain}/")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', $user->email)
                ->where('brand.code', BusinessCode::LickAndBite->value)
            );

        $this->actingAs($user)
            ->get("http://{$jerseyDomain}/")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.email', $user->email)
                ->where('brand.code', BusinessCode::PitchAndThread->value)
            );
    }

    public function test_filament_panel_access_enforces_spatie_roles(): void
    {
        $panel = Filament::getPanel('admin');

        $customer = User::factory()->create();
        $this->assertFalse($customer->canAccessPanel($panel));

        $adminRole = Role::create(['name' => 'super_admin']);
        $admin = User::factory()->create();
        $admin->assignRole($adminRole);

        $this->assertTrue($admin->canAccessPanel($panel));
    }

    public function test_cross_subdomain_session_cookie_defaults_are_configured(): void
    {
        $this->assertSame('lax', config('session.same_site'));
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame(15, config('platform.paystack_reservation_ttl_minutes'));
    }

    public function test_database_connection_in_tests_is_postgresql(): void
    {
        $this->assertSame('pgsql', config('database.default'));
        $this->assertSame('lick_and_bite_platform_test', config('database.connections.pgsql.database'));
    }
}
