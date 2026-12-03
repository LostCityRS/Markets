<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Http\Request;
use LogicException;

final class Market
{
    public const YEARS = [2004, 2005];

    public static function explicitWorld(?Request $request = null): ?int
    {
        $request ??= request();
        $segment = $request->segment($request->segment(1) === 'api' ? 2 : 1);

        return in_array($segment, ['2004', '2005'], true) ? (int) $segment : null;
    }

    public static function world(): int
    {
        return self::explicitWorld() ?? 2004;
    }

    public static function splitAt(): CarbonImmutable
    {
        $value = config('market.split_at');
        $date = is_string($value) ? DateTimeImmutable::createFromFormat(DATE_ATOM, $value) : false;

        if (! $date || $date->format(DATE_ATOM) !== $value || $date->getOffset() !== 0) {
            throw new LogicException('MARKET_SPLIT_AT must be an ISO-8601 UTC timestamp, e.g. 2026-12-15T18:00:00+00:00.');
        }

        return CarbonImmutable::instance($date);
    }

    public static function hasSplit(): bool
    {
        return config('market.enable_2005') && self::splitAt()->lessThanOrEqualTo(now());
    }

    public static function routeName(string $name, ?int $world = null): string
    {
        $world ??= self::explicitWorld();

        return $world ? "market.$world.$name" : $name;
    }

    public static function key(string $key, ?int $world = null): string
    {
        return 'market:'.($world ?? self::world()).':'.$key;
    }
}
