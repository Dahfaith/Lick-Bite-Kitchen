<?php

namespace App\Http\Middleware;

use App\Enums\BusinessCode;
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
        $scheme = (string) config('platform.scheme', 'http');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brand' => [
                'code' => $businessCode->value,
                'name' => $businessCode->displayName(),
                'tagline' => $businessCode->tagline(),
                'theme' => $businessCode->themeAttribute(),
                'mainUrl' => sprintf('%s://%s', $scheme, config('platform.main_domain')),
                'jerseyUrl' => sprintf('%s://%s', $scheme, config('platform.jersey_domain')),
            ],
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
