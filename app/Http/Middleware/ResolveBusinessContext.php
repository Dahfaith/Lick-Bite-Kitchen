<?php

namespace App\Http\Middleware;

use App\Enums\BusinessCode;
use Closure;
use Illuminate\Http\Request;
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

        return $next($request);
    }
}
