<?php

use Illuminate\Support\Carbon;

it('only shows the winter theme during December 2026 UTC', function (string $time, bool $winter) {
    $this->travelTo(Carbon::parse($time), function () use ($winter) {
        $response = $this->withoutVite()->get('/')->assertOk();

        if ($winter) {
            $response->assertSee('text-white market-winter');
        } else {
            $response->assertDontSee('text-white market-winter');
        }
    });
})->with([
    ['2026-11-30T23:59:59Z', false],
    ['2026-12-01T00:00:00Z', true],
    ['2026-12-31T23:59:59Z', true],
    ['2027-01-01T00:00:00Z', false],
]);
