<?php

namespace App\Http\Middleware;

use App\Enums\BusinessCode;
use App\Models\Branch;
use App\Models\Business;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var BusinessCode $businessCode */
        $businessCode = $request->attributes->get('business_code', BusinessCode::LickAndBite);

        /** @var Business|null $business */
        $business = $request->attributes->get('business');
        $scheme = (string) config('platform.scheme', 'http');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brand' => [
                'code' => $businessCode->value,
                'name' => $business !== null ? $business->name : $businessCode->displayName(),
                'tagline' => ($business !== null && $business->tagline !== null) ? $business->tagline : $businessCode->tagline(),
                'theme' => $businessCode->themeAttribute(),
                'mainUrl' => sprintf('%s://%s', $scheme, config('platform.main_domain')),
                'jerseyUrl' => sprintf('%s://%s', $scheme, config('platform.jersey_domain')),
                'branches' => $business
                    ? $business->branches->map(fn (Branch $branch): array => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'slug' => $branch->slug,
                        'city' => $branch->city,
                    ])->values()->all()
                    : [],
                'paymentMethods' => [
                    'paystack' => $business ? (bool) $business->allow_paystack : true,
                    'payOnDelivery' => $business ? (bool) $business->allow_pay_on_delivery : false,
                    'payOnPickup' => $business ? (bool) $business->allow_pay_on_pickup : false,
                ],
            ],
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
