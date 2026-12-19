<?php

use App\Events\ListingEvent;
use App\Models\Banner;
use App\Models\Item;
use App\Models\Listing;
use App\Models\User;
use App\Services\UsernameService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

function open2005Market(): void
{
    config(['market.enable_2005' => true, 'market.split_at' => now()->subHour()->utc()->toIso8601String()]);
}

function marketItem(int $world, array $data = []): Item
{
    return Item::factory()->create(['world' => $world, ...$data]);
}

function marketListing(Item $item, array $data = []): int
{
    return DB::table('listings')->insertGetId([
        'world' => $item->world,
        'item_id' => $item->id,
        'type' => 'sell',
        'price' => 1250,
        'quantity' => 5,
        'username' => 'market_guest',
        'updated_at' => now(),
        ...$data,
    ]);
}

it('keeps the entire 2005 market closed before cutover', function () {
    config(['market.enable_2005' => false]);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('market.world', 2004)->where('market.otherUrl', null));
    $this->get('/2005')->assertNotFound();
    $this->getJson('/api/2005/items?q=dragon')->assertNotFound();
    $this->postJson('/2005/listings')->assertNotFound();

    config(['market.enable_2005' => true, 'market.split_at' => now()->addHour()->utc()->toIso8601String()]);
    $this->get('/2005')->assertNotFound();
    $this->get('/')->assertOk();
});

it('defaults to 2005 only after release and preserves legacy 2004 URLs', function () {
    open2005Market();

    $this->get('/?tab=sell')->assertRedirect('/2005?tab=sell');
    $this->get('/2004?tab=sell')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('market.world', 2004)->where('market.otherUrl', '/2005?tab=sell'));
    $this->get('/2005?tab=sell')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('market.world', 2005)->where('market.otherUrl', '/2004?tab=sell'));
    $this->get('/2005/listings/create')->assertRedirect('/2005/login');
    $this->get('/items/shark')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('market.world', 2004));
});

it('isolates search, API list caches, and direct listing lookups', function () {
    open2005Market();
    $old = marketItem(2004, ['name' => 'Market fixture', 'slug' => 'market_fixture', 'game_id' => 900001]);
    $new = marketItem(2005, ['name' => 'Market fixture', 'slug' => 'market_fixture', 'game_id' => 900001]);
    $other = marketItem(2005, ['name' => 'Market fixture only', 'slug' => 'market_fixture_only', 'game_id' => 900002]);
    $oldListing = marketListing($old);
    $newListing = marketListing($new);

    $this->getJson('/api/2004/items?q=market_fixture')->assertJsonFragment(['id' => $old->id])->assertJsonMissing(['id' => $new->id]);
    $this->getJson('/api/2005/items?q=market_fixture')->assertJsonFragment(['id' => $other->id])->assertJsonMissing(['id' => $old->id]);
    $this->getJson('/api/2004/listings?type=sell')->assertJsonPath('0.id', $oldListing);
    $this->getJson('/api/2005/listings?type=sell')->assertJsonPath('0.id', $newListing);
    $this->getJson('/api/2005/listings/'.$oldListing)->assertNotFound();
    $this->getJson('/api/2004/items/'.$new->id)->assertNotFound();
    $this->get('/2004/items/market_fixture_only')->assertNotFound()->assertInertia(fn (Assert $page) => $page
        ->component('errors/index/page')->where('unavailableItem', 'Market fixture only'));
});

it('stages the release catalog without changing 2004 and accepts coins only as payment', function () {
    Item::forMarket(2004)->whereIn('game_id', [995, 3209])->update(['is_listable' => false]);
    Item::forMarket(2004)->where('game_id', 2259)->update(['slug' => 'cheese_tom_batta']);
    marketItem(2004, ['game_id' => 2884, 'slug' => 'chompy_bird_obj']);
    $legacy = fn () => DB::table('items')->where('world', 2004)->orderBy('id')->get()->toJson();
    $before = $legacy();
    $this->artisan('market:stage-2005')->assertSuccessful();
    expect($legacy())->toBe($before);
    $this->assertDatabaseHas('items', ['world' => 2005, 'game_id' => 2884, 'is_listable' => false]);
    $this->assertDatabaseHas('items', ['world' => 2005, 'game_id' => 2259, 'slug' => 'cheese_tom_batta']);

    $new = Item::forMarket(2005)->active()->listable()->whereBetween('game_id', [3894, 4088])
        ->orderBy('game_id')->pluck('slug')->all();
    expect($new)->toBe([
        'iron_sickle', 'mm_reinitialisation_hint', 'mm_eye_of_gnome', 'mm_monkey_nuts',
        'mm_monkey_bar', 'mm_banana_stew', 'damp_tinderbox', 'dragon_platelegs',
    ]);

    open2005Market();
    $this->getJson('/api/2005/items?q=dlegs')->assertJsonPath('0.game_id', 4087);
    $this->getJson('/api/2005/items?q=sulphur')->assertJsonPath('0.game_id', 3209);
    $this->getJson('/api/2005/items?q=sliding&offer=true')->assertExactJson([]);
    $this->getJson('/api/2005/items?q=coins')->assertExactJson([]);
    $this->getJson('/api/2004/items?q=dragon_platelegs')->assertExactJson([]);
    $this->get('/2004/items/dragon_platelegs')->assertNotFound();

    $user = User::factory()->create()->fresh();
    foreach ([2004 => 'shark', 2005 => 'dragon_platelegs'] as $world => $slug) {
        $user->usernames()->create(['username' => 'merchant', 'world' => $world]);
        $coins = Item::forMarket($world)->where('game_id', 995)->firstOrFail();
        $this->getJson("/api/$world/items?q=coins&offer=true")->assertJsonPath('0.id', $coins->id);
        $page = $this->actingAs($user)->get("/$world/items/$slug")->assertOk();
        $form = $page->viewData('page')['props']['listingForm']->toArray();
        expect($form['offers'][0]['items'][0]['item_id'])->toBe($coins->id);
        $form['username'] = 'merchant';
        $form['quantity'] = 1;
        $form['offers'][0]['items'][0]['quantity'] = 500;
        $this->postJson("/$world/listings", [...$form, 'item_id' => $coins->id])->assertJsonValidationErrors('item_id');
        $this->post("/$world/listings", $form)->assertRedirect("/$world/items/$slug");
        $id = DB::table('listings')->where('world', $world)->sole()->id;
        $this->post("/$world/listing/$id/sell", ['id' => $id, 'quantity' => 1, 'offers' => $form['offers']])
            ->assertRedirect("/$world/listings");
        $this->get("/$world/items/$slug")->assertInertia(fn (Assert $page) => $page->where('soldListings.data.0.id', $id));
    }
});

it('shares only pre-split sales while keeping later listings local', function () {
    open2005Market();
    $old = Item::forMarket(2004)->where('slug', 'shark')->firstOrFail();
    marketItem(2005, ['game_id' => 995, 'slug' => 'coins']);
    $new = marketItem(2005, ['game_id' => $old->game_id, 'slug' => 'shark']);
    $shared = marketListing($old, ['sold_at' => now()->subHours(2)]);
    $newOldSale = marketListing($old, ['sold_at' => now()->subMinutes(10)]);
    $newNewSale = marketListing($new, ['sold_at' => now()->subMinutes(5)]);
    $oldActive = marketListing($old);
    $newActive = marketListing($new);

    $this->get('/2005/sales')->assertInertia(fn (Assert $page) => $page
        ->has('listings.data', 2)->where('listings.data.0.id', $newNewSale)->where('listings.data.1.id', $shared));
    $this->get('/2004/sales')->assertInertia(fn (Assert $page) => $page
        ->has('listings.data', 2)->where('listings.data.0.id', $newOldSale)->where('listings.data.1.id', $shared));
    $this->get('/2005/items/shark?type=sell')->assertInertia(fn (Assert $page) => $page
        ->has('listings.data', 1)->where('listings.data.0.id', $newActive)
        ->has('soldListings.data', 2)->where('soldListings.data.0.id', $newNewSale)->where('soldListings.data.1.id', $shared));
    $this->get('/2004/items/shark?type=sell')->assertInertia(fn (Assert $page) => $page
        ->has('listings.data', 1)->where('listings.data.0.id', $oldActive)
        ->has('soldListings.data', 2)->where('soldListings.data.0.id', $newOldSale)->where('soldListings.data.1.id', $shared));
});

it('rejects cross-world and untradeable items in both listing and offer payloads', function () {
    open2005Market();
    $user = User::factory()->create();
    $user->usernames()->create(['username' => 'market_guest']);
    $old = marketItem(2004);
    $new = marketItem(2005);
    $untradeable = marketItem(2005, ['is_listable' => false]);
    $payload = fn ($item, $offer) => [
        'item_id' => $item->id,
        'type' => 'sell',
        'quantity' => 1,
        'username' => 'market_guest',
        'offers' => [['title' => 'For each item:', 'items' => [[
            'item_id' => $offer->id,
            'quantity' => 1,
            'item' => $offer->only(['id', 'game_id', 'name', 'slug', 'cost']),
        ]]]],
    ];
    $this->actingAs($user)->postJson('/2005/listings', $payload($new, $new))->assertUnprocessable()->assertJsonValidationErrors('username');
    $user->usernames()->create(['username' => 'market_guest', 'world' => 2005]);
    $this->postJson('/2005/listings', $payload($old, $new))->assertUnprocessable()->assertJsonValidationErrors('item_id');
    $this->postJson('/2005/listings', $payload($new, $old))->assertUnprocessable()->assertJsonValidationErrors('offers.0.items.0.item_id');
    $this->postJson('/2005/listings', $payload($untradeable, $new))->assertUnprocessable()->assertJsonValidationErrors('item_id');
    $this->postJson('/2005/listings', $payload($new, $untradeable))->assertUnprocessable()->assertJsonValidationErrors('offers.0.items.0.item_id');
    $this->post('/2005/listings', $payload($new, $new))->assertRedirect('/2005/items/'.$new->slug);
    $this->assertDatabaseHas('listings', ['world' => 2005, 'item_id' => $new->id, 'user_id' => $user->id]);
    $id = DB::table('listings')->where('world', 2005)->value('id');
    $this->delete('/2004/listings/'.$id)->assertNotFound();
    $this->assertDatabaseHas('listings', ['id' => $id, 'deleted_at' => null]);

    $sale = ['id' => $id, 'quantity' => 1, 'offers' => $payload($new, $new)['offers']];
    $this->postJson('/2004/listing/'.$id.'/sell', $sale)->assertNotFound();
    $this->postJson('/2005/listing/'.$id.'/sell', [...$sale, 'offers' => $payload($new, $old)['offers']])
        ->assertUnprocessable()->assertJsonValidationErrors('offers.0.items.0.item_id');
    $this->post('/2005/listing/'.$id.'/sell', $sale)->assertRedirect('/2005/listings');
    $listing = Listing::withoutGlobalScope('market')->findOrFail($id);
    expect($listing->sold_at)->not->toBeNull()
        ->and((new ListingEvent($listing))->broadcastOn()->name)->toBe('listings.2005');
    $this->actingAs($user->fresh())->get('/2004/sales')->assertInertia(fn (Assert $page) => $page->has('listings.data', 0));
    $this->get('/2005/sales')->assertInertia(fn (Assert $page) => $page->has('listings.data', 1));
});

it('syncs 2005 ownership without transferring a same-name 2004 character or listing', function () {
    open2005Market();
    $owner2004 = User::factory()->create();
    $owner2005 = User::factory()->create();
    $owner2004->usernames()->create(['username' => 'market_guest']);
    $old = marketListing(marketItem(2004), ['user_id' => $owner2004->id]);
    $new = marketListing(marketItem(2005));
    config(['services.username_api.url_2005' => 'https://fixture.invalid/2005']);
    Http::fake(['https://fixture.invalid/2005*' => Http::response(['usernames' => ['market_guest']])]);

    UsernameService::updateUsernamesForUser($owner2005, 2005);

    $this->assertDatabaseHas('usernames', ['world' => 2004, 'username' => 'market_guest', 'user_id' => $owner2004->id]);
    $this->assertDatabaseHas('usernames', ['world' => 2005, 'username' => 'market_guest', 'user_id' => $owner2005->id]);
    $this->assertDatabaseHas('listings', ['id' => $old, 'user_id' => $owner2004->id]);
    $this->assertDatabaseHas('listings', ['id' => $new, 'user_id' => $owner2005->id]);
});

it('shares item event banners by game item rather than world-specific row ID', function () {
    open2005Market();
    $old = Item::forMarket(2004)->where('slug', 'shark')->firstOrFail();
    $new = marketItem(2005, ['game_id' => $old->game_id, 'slug' => 'shark', 'name' => 'Shark']);
    $banner = Banner::factory()->create(['is_active' => true]);
    $banner->items()->attach($old->id);

    $this->getJson('/api/2005/items?q=shark&include_banners=1')
        ->assertJsonPath('0.id', $new->id)
        ->assertJsonPath('0.banners.0.id', $banner->id);
});
