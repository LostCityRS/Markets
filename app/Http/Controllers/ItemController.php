<?php

namespace App\Http\Controllers;

use App\Data\Banner\BannerData;
use App\Data\Item\ItemData;
use App\Data\Item\ItemFormData;
use App\Data\Listing\ListingData;
use App\Data\Listing\ListingFormData;
use App\Data\Listing\ListingOfferData;
use App\Data\Listing\ListingOfferItemData;
use App\Http\Traits\HandlesListingType;
use App\Models\Banner;
use App\Models\Item;
use App\Models\Listing;
use App\Pages\ItemsShowPage;
use App\Services\Market;
use App\Services\UsernameService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\PaginatedDataCollection;
use Spatie\LaravelData\Support\Lazy\ClosureLazy;

class ItemController
{
    use HandlesListingType;

    public function show(Request $request, string $item)
    {
        $slug = $item;
        $item = Item::forMarket()->active()->listable()->where('slug', $slug)->first();
        if (! $item) {
            $other = Market::world() === 2005 ? 2004 : 2005;
            $alternate = Market::hasSplit()
                ? Item::forMarket($other)->active()->listable()->where('slug', $slug)->first()
                : null;
            abort_unless($alternate, 404);

            return inertia('errors/index/page', ['status' => 404, 'unavailableItem' => $alternate->name])
                ->toResponse($request)
                ->setStatusCode(404);
        }

        $listingType = $this->getListingType($request);

        $listings = $item->listings()
            ->with('offers.items.item')
            ->active()
            ->where('type', $listingType)
            ->paginate(20);

        return inertia('items/show/page', new ItemsShowPage(
            listingType: $listingType,
            item: ClosureLazy::closure(fn () => ItemData::from($item)),
            listingForm: ClosureLazy::closure(fn () => $this->getListingFormData($item, $listingType)),
            listings: ListingData::collect($listings, PaginatedDataCollection::class),
            soldListings: ClosureLazy::closure(fn () => ListingData::collect($this->getSoldListings($item, (int) $request->input('sold_page', 1)), PaginatedDataCollection::class)),
            usernames: ClosureLazy::closure(fn () => UsernameService::getAuthenticatedUsernames()),
            banners: ClosureLazy::closure(fn () => BannerData::collect(Banner::active()->forGameItem($item->game_id)->get(), DataCollection::class)),
        ));
    }

    protected function getSoldListings(Item $item, int $page = 1)
    {
        $splitAt = Market::world() === 2005 ? Market::splitAt() : null;

        $salesPage = cache()->tags(Market::key("item_sales_{$item->id}"))->remember(
            "sold_page_{$item->id}_$page:".$splitAt?->getTimestamp(),
            now()->addMinutes(30),
            function () use ($item, $page, $splitAt) {
                $sales = Listing::query()->where('item_id', $item->id);

                if ($splitAt) {
                    $legacyItem = Item::forMarket(2004)->where('game_id', $item->game_id)->select('items.id');
                    $sales = Listing::withoutGlobalScope('market')->where(function ($query) use ($item, $legacyItem, $splitAt) {
                        $query->where(fn ($current) => $current->where('world', 2005)->where('item_id', $item->id))
                            ->orWhere(fn ($legacy) => $legacy->where('world', 2004)
                                ->whereIn('item_id', $legacyItem)
                                ->where('sold_at', '<', $splitAt));
                    });
                }

                return $sales->with('offers.items.item')
                    ->whereNotNull('sold_at')
                    ->orderByDesc('sold_at')
                    ->paginate(perPage: 10, pageName: 'sold_page', page: $page);
            }
        );

        return $salesPage->withPath(request()->url())->withQueryString();
    }

    protected function getLatestUsername()
    {
        return Auth::user()?->listings()->latest()->value('username') ?? '';
    }

    protected function getListingFormData(Item $item, $listingType)
    {
        $coins = Item::forMarket()->where('game_id', 995)->firstOrFail();

        return new ListingFormData(
            id: null,
            type: $listingType,
            quantity: null,
            notes: '',
            username: $this->getLatestUsername(),
            item_id: $item->id,
            offers: ListingOfferData::collect([
                new ListingOfferData(
                    id: null,
                    listingId: null,
                    title: 'For each item:',
                    items: ListingOfferItemData::collect([
                        new ListingOfferItemData(
                            id: null,
                            listingOfferId: null,
                            quantity: 0,
                            item_id: $coins->id,
                            item: ItemFormData::from($coins)
                        ),
                    ], DataCollection::class)
                ),
            ], DataCollection::class),

            usernames: UsernameService::getAuthenticatedUsernames()
        );
    }
}
