<?php

namespace App\Http\Middleware;

use App\Services\Market;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MarketRelease
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Market::explicitWorld($request) === 2005 && ! Market::hasSplit()) {
            return response('2005 Market is not open.', 404)->header('Cache-Control', 'no-store');
        }

        if ($request->isMethodSafe() && $request->path() === '/' && Market::hasSplit()) {
            return to_route('market.2005.home', $request->query())->header('Cache-Control', 'no-store');
        }

        return $next($request);
    }
}
