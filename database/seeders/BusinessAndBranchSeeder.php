<?php

namespace Database\Seeders;

use App\Enums\BusinessCode;
use App\Models\Branch;
use App\Models\Business;
use Illuminate\Database\Seeder;

class BusinessAndBranchSeeder extends Seeder
{
    public function run(): void
    {
        $kitchen = Business::query()->updateOrCreate(
            ['code' => BusinessCode::LickAndBite->value],
            [
                'name' => BusinessCode::LickAndBite->displayName(),
                'tagline' => BusinessCode::LickAndBite->tagline(),
                'logo_path' => '/images/lick-and-bite-logo.jpg',
                'allow_paystack' => true,
                'allow_pay_on_delivery' => true,
                'allow_pay_on_pickup' => true,
                'offline_confirmation_deadline_hours' => (int) config('platform.offline_confirmation_deadline_hours', 24),
                'is_active' => true,
            ]
        );

        $jersey = Business::query()->updateOrCreate(
            ['code' => BusinessCode::PitchAndThread->value],
            [
                'name' => BusinessCode::PitchAndThread->displayName(),
                'tagline' => BusinessCode::PitchAndThread->tagline(),
                'logo_path' => null,
                'allow_paystack' => true,
                'allow_pay_on_delivery' => false,
                'allow_pay_on_pickup' => true,
                'offline_confirmation_deadline_hours' => (int) config('platform.offline_confirmation_deadline_hours', 24),
                'is_active' => true,
            ]
        );

        // Operating hours and reservation capacities are intentionally left null so
        // administrators configure them independently per branch in Filament.
        $osogbo = Branch::query()->updateOrCreate(
            ['slug' => 'osogbo'],
            [
                'name' => 'Osogbo',
                'city' => 'Osogbo',
                'state' => 'Osun',
                'is_active' => true,
            ]
        );

        $ilesha = Branch::query()->updateOrCreate(
            ['slug' => 'ilesha'],
            [
                'name' => 'Ilesha',
                'city' => 'Ilesha',
                'state' => 'Osun',
                'is_active' => true,
            ]
        );

        foreach ([$kitchen, $jersey] as $business) {
            foreach ([$osogbo, $ilesha] as $branch) {
                $business->branches()->syncWithoutDetaching([
                    $branch->id => [
                        'is_active' => true,
                    ],
                ]);
            }
        }
    }
}
