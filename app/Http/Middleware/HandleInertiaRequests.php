<?php

namespace App\Http\Middleware;

use App\Data\Banner\BannerData;
use App\Data\Shared\SharedData;
use App\Data\Shared\UserData;
use App\Models\Banner;
use App\Services\Market;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Spatie\LaravelData\DataCollection;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request)
    {
        return parent::version($request);
    }

    public function share(Request $request)
    {
        $state = new SharedData(
            user: fn () => Auth::check() ? UserData::from(Auth::user()) : null,
            globalBanners: fn () => cache()->remember('banners_global_active', 3600, function () {
                return BannerData::collect(Banner::active()->global()->orderByRaw('event_at IS NULL, event_at ASC')->get(), DataCollection::class);
            })
        );

        $world = Market::world();
        $other = $world === 2005 ? 2004 : 2005;
        $split = Market::hasSplit();
        $uri = $request->getRequestUri();
        $path = Market::explicitWorld($request) ? substr($uri, 5) : $uri;

        return array_merge(parent::share($request), $state->toArray(), [
            'market' => [
                'world' => $world,
                'splitAt' => $split ? Market::splitAt()->toIso8601String() : null,
                'otherUrl' => $split ? "/$other$path" : null,
            ],
        ]);
    }
}
