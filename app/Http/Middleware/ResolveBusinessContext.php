<?php

namespace App\Http\Middleware;

use App\Enums\BusinessCode;
use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class ResolveBusinessContext
{
    /**
     * Resolve the active storefront business context from the incoming hostname.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $jerseyDomain = strtolower((string) config('platform.jersey_domain'));

        $businessCode = $host === $jerseyDomain
            ? BusinessCode::PitchAndThread
            : BusinessCode::LickAndBite;

        $request->attributes->set('business_code', $businessCode);
        app()->instance(BusinessCode::class, $businessCode);

        $business = null;

        if (Schema::hasTable('businesses')) {
            $business = Business::query()
                ->with(['branches' => fn ($query) => $query
                    ->where('branches.is_active', true)
                    ->wherePivot('is_active', true)
                    ->orderBy('branches.name')])
                ->where('code', $businessCode->value)
                ->first();
        }

        if ($business !== null) {
            $request->attributes->set('business', $business);
            app()->instance(Business::class, $business);
        }

        return $next($request);
    }
}
