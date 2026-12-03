<?php

use App\Http\Controllers\Api\ItemController;
use App\Http\Controllers\Api\ListingController;
use App\Services\Market;
use Illuminate\Support\Facades\Route;

$routes = function (): void {
    Route::get('/items', [ItemController::class, 'index'])->name('api.items.index');
    Route::get('/items/{item}', [ItemController::class, 'show'])->name('api.items.show');

    Route::get('/listings', [ListingController::class, 'index'])->name('api.listings.index');
    Route::get('/listings/{listing}', [ListingController::class, 'show'])->name('api.listings.show');
};

$routes();
foreach (Market::YEARS as $world) {
    Route::prefix((string) $world)->name("market.$world.")->group($routes);
}
