<?php

namespace App\Http\Controllers\Api;

use App\Data\Item\ItemData;
use App\Data\Listing\ListingData;
use App\Http\Traits\HandlesListingType;
use App\Models\Banner;
use App\Models\Item;
use Illuminate\Http\Request;
use Spatie\LaravelData\PaginatedDataCollection;

class ItemController
{
    use HandlesListingType;

    public function index(Request $request)
    {
        $search = $request->query('q');

        if (! $search) {
            return response()->json([]);
        }

        $items = Item::forMarket()->active()
            ->unless($request->boolean('include_unlisted'), function ($query) use ($request) {
                $query->where(Item::listingFilter($request->boolean('offer')));
            })
            ->where(function ($q) use ($search) {
                $q->where('name', 'LIKE', '%' . $search . '%')
                    ->orWhere('slug', 'LIKE', '%' . str_replace(' ', '_', $search) . '%')
                    ->orWhereRaw('LOWER(search_aliases) LIKE ?', ['%' . strtolower($search) . '%']);
            })
            ->orderByRaw('CHAR_LENGTH(name)')
            ->limit(5)
            ->get();

        if ($request->boolean('include_banners')) {
            $items->each(fn (Item $item) => $item->setRelation('banners', Banner::active()->forGameItem($item->game_id)->get()));
        }

        return response()->json(ItemData::collect($items));
    }

    public function show(Request $request, Item $item)
    {
        abort_unless($item->is_active && $item->is_listable, 404);

        $listingType = $this->getListingType($request);

        $listings = $item->listings()
            ->with('offers.items.item')
            ->active()
            ->where('type', $listingType)
            ->paginate(20);

        return response()->json(ListingData::collect($listings, PaginatedDataCollection::class));
    }
}
