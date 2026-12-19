<?php

namespace App\Console\Commands;

use App\Models\Item;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class Stage2005Catalog extends Command
{
    protected $signature = 'market:stage-2005 {export? : Path to an item export in the bundled format}';

    protected $description = 'Stage the 2005 catalog and item sets without altering 2004';

    // These player items were non-tradeable in 274, so their old listability isn't a Market exclusion.
    private const NEWLY_TRADEABLE = [1724, 3146, 3148, 3209, 3216, 3224];

    private function listable(string $slug, ?Item $base): bool
    {
        // The cache also flags puzzle tiles, temporary gear and unused props as tradeable.
        if (str_starts_with($slug, 'reinitialisation_') || str_starts_with($slug, 'castlewars_')
            || str_starts_with($slug, 'regicide_alchemy_symbol')
            || in_array($slug, ['coins', 'reinit', 'banana_left', 'viking_red_splat', 'readbook_dummy', 'mm_monkey_magic', 'mm_monkey_wrench'], true)) {
            return false;
        }

        return ! $base || $base->is_listable || in_array($base->game_id, self::NEWLY_TRADEABLE, true);
    }

    public function handle(): int
    {
        $path = $this->argument('export') ?? storage_path('app/private/obj-289.json');
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException("Catalog export is not readable: $path");
        }

        $rows = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        Validator::make(['items' => $rows], [
            'items' => ['required', 'list'],
            'items.*.id' => ['required', 'integer', 'min:0', 'max:999999', 'distinct'],
            'items.*.debugname' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9_+&\-]+$/', 'distinct'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.cost' => ['required', 'integer', 'min:0'],
            'items.*.desc' => ['present', 'nullable', 'string'],
            'items.*.tradeable' => ['required', 'boolean'],
        ])->validate();
        $rows = collect($rows)->keyBy('id');
        $legacy = Item::forMarket(2004)->get()->keyBy('game_id');
        $missing = $legacy->where('is_set', false)->where('is_active', true)->where('is_listable', true)->keys()->diff($rows->keys());
        if ($missing->isNotEmpty()) {
            throw new RuntimeException('Export is missing active 2004 item IDs: '.$missing->implode(', '));
        }
        $coins = $rows->get(995);
        if (! $coins || $coins['debugname'] !== 'coins' || ! $coins['tradeable']) {
            throw new RuntimeException('2005 export must contain tradeable coins (ID 995).');
        }

        $published = Item::forMarket(2005)->get()->keyBy('game_id');
        $removed = $published->where('is_set', false)->keys()->diff($rows->keys());
        if ($removed->isNotEmpty()) {
            throw new RuntimeException('Resolve removed 2005 item IDs before restaging: '.$removed->implode(', '));
        }
        $publishedBySlug = $published->keyBy('slug');
        $rows = $rows->map(function (array $row) use ($legacy, $published, $publishedBySlug) {
            $id = (int) $row['id'];
            $base = $legacy->get($id);
            // Live batta URLs predate the '+' in the packed object names.
            if ($base && $base->slug === str_replace('+', '_', $row['debugname'])) {
                $row['debugname'] = $base->slug;
            }
            if ($published->has($id) && $published[$id]->slug !== $row['debugname']) {
                throw new RuntimeException("2005 item $id changed slug; handle the existing links explicitly.");
            }
            $existingSlug = $publishedBySlug->get($row['debugname']);
            if ($existingSlug && $existingSlug->game_id !== $id) {
                throw new RuntimeException("2005 slug {$row['debugname']} is already assigned to a different ID.");
            }
            if ($row['tradeable'] && ! is_file(public_path("img/items/{$row['debugname']}.webp"))) {
                throw new RuntimeException("Missing icon for 2005 item $id ({$row['debugname']}).");
            }

            return [
                'world' => 2005,
                'game_id' => $id,
                'name' => $id === 3146 ? 'Poorly cooked karambwan' : $row['name'],
                'slug' => $row['debugname'],
                'cost' => $row['cost'],
                'description' => $row['desc'],
                'is_active' => $base?->is_active ?? true,
                'is_listable' => $row['tradeable'] && $this->listable($row['debugname'], $base),
                'is_set' => false,
                'search_aliases' => $base?->getRawOriginal('search_aliases'),
            ];
        });

        DB::transaction(function () use ($rows, $legacy) {
            $setComponents = DB::table('item_set_components')->whereIn('set_item_id', $legacy->where('is_set', true)->pluck('id'))->get()->groupBy('set_item_id');
            $byLegacyId = $legacy->keyBy('id');
            $sets = $legacy->where('is_set', true)->map(function (Item $set) use ($rows, $byLegacyId, $setComponents) {
                $components = $setComponents->get($set->id);
                if (! $components || $components->isEmpty()) {
                    throw new RuntimeException("Item set {$set->slug} has no components.");
                }
                $listable = $components->every(fn ($component) => $rows->get($byLegacyId[$component->item_id]->game_id)['is_listable'] ?? false);
                $row = $set->getRawOriginal();
                unset($row['id']);

                return [...$row, 'world' => 2005, 'is_listable' => $set->is_listable && $listable];
            });

            foreach ($rows->union($sets)->chunk(250) as $chunk) {
                DB::table('items')->upsert($chunk->values()->all(), ['world', 'game_id'], ['name', 'cost', 'description', 'is_listable']);
            }

            Item::forMarket(2005)->where('game_id', 4087)->whereNull('search_aliases')
                ->update(['search_aliases' => json_encode(['dlegs', 'd legs', 'dragon legs'])]);

            if (! Item::forMarket(2005)->active()->where('game_id', 995)->exists()) {
                throw new RuntimeException('Coins must be active for 2005 offers.');
            }

            $newIds = Item::forMarket(2005)->pluck('id', 'game_id');
            foreach ($setComponents->flatten(1) as $component) {
                $componentId = $newIds->get($byLegacyId[$component->item_id]->game_id);
                if (! $componentId) {
                    throw new RuntimeException("No 2005 equivalent for set component {$component->item_id}.");
                }
                DB::table('item_set_components')->updateOrInsert([
                    'set_item_id' => $newIds[$byLegacyId[$component->set_item_id]->game_id],
                    'item_id' => $componentId,
                ], ['quantity' => $component->quantity]);
            }
        });

        $this->info("Staged {$rows->count()} game items and ".$legacy->where('is_set', true)->count().' sets for 2005.');

        return self::SUCCESS;
    }
}
