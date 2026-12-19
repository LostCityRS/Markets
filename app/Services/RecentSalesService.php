<?php

namespace App\Services;

use App\Models\Listing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;

class RecentSalesService
{
    public function fetch(int $page = 1): LengthAwarePaginator
    {
        $sales = Cache::tags(Market::key('home_listings'))->remember(
            "recent_sales_page_{$page}",
            now()->addMinutes(5),
            fn () => Listing::salesHistory()
                ->with('item', 'offers.items.item')
                ->where('sold_at', '>=', now()->subDay())
                ->paginate(20, ['*'], 'page', $page)
        );

        return $sales->withPath(request()->url());
    }
}
