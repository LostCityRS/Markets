# 2005 Market release runbook

## Stage with 2005 closed

1. Back up the database and verify that the backup can be restored. Test the migrations against a production-shaped copy. Keep `MARKET_2005_ENABLED=false` in the deployment; `/`, existing links, and the legacy API continue to serve 2004.
2. Build client and SSR assets with `npm run build-only` (regenerates the named-route manifest). Run `php artisan migrate --force`, then `php artisan market:stage-2005`. Deploy the matching `public/img/items` assets. Existing catalog, listings, and verified character rows become 2004; the stage command writes only 2005 catalog rows and set components.
3. Rebuild config/route caches and restart the long-running Laravel, queue, and SSR processes used by the deployment. Verify `/` and `/items/shark` still serve 2004, `/2005` and `/api/2005/items` return 404, and existing 2004 logins, posts, and listings still work.

### Catalog provenance

The 2026-12-19 snapshot in `storage/app/private/obj-289.json` matches the members cache packed with LostCityRS Content `67c23e15a6da049b491241bc9792af63dd2ef5fd` and Engine-TS `407eacb13a03237e8c07f49f3725e04fe7e00d40`. It includes 2,660 objects, covering every named tradeable non-certificate item. The 127 additional WebPs were rendered using Client-TS `1e8d2b82f6d533ab4f3fa322b5a492e37041d567`.

Of 124 objects added after revision 274, 67 have the game's tradeable flag but only eight are player items for the Market. Check the release catalog test for the expected list. Review changes against game scripts as well as flags: the cache includes puzzle graphics, temporary Castle Wars gear and unused props. Coins are payment only. The Market distinguishes poorly cooked karambwan from normal cooked karambwan because the game gives both the same name.

Compare the actual release export against the bundled snapshot. For an updated export, pass its file to `php artisan market:stage-2005 /path/to/export.json`. Supply a JSON list with `id`, `debugname`, `name`, `cost`, `desc`, and boolean `tradeable`; publish the matching WebPs before staging. The importer rejects missing tradeable art, missing active 2004 IDs, and collisions or renames of published 2005 IDs. It doesn't delete rows: if the final catalog removes a previously staged ID, the importer stops so the removal can be reconciled explicitly.

## Activate only after the game is playable

- The Market split at 2026-12-19 16:50:44 UTC. All 734 listings open at the split were copied once to 2005 after verifying character ownership. The copies keep their original expiry and independent offers. Do not repeat this import or change the split timestamp.
- Configure `USERNAME_API_URL_2005` against the verified 2005 character database. It must return the same authenticated `{"usernames":[...]}` contract as `USERNAME_API_URL`, with JWT verification configured. Test sync and posting with a 2005 character, including a same-name 2004 character controlled by another account. Discord account sessions and account bans are shared; verified character ownership is per world. No 2004 ownership is inferred for 2005.
- Rehearse with the gate on in an isolated environment: switch between the same item and between tabs; check Dragon platelegs and its sprite in 2005 only; post and record a sale in 2005 with 2004 open in another tab. Verify Recent Sales, APIs, and realtime updates stay in their own markets. Check the shared pre-split history divider on an existing item.
- Set `MARKET_SPLIT_AT` to the agreed immutable UTC timestamp with `+00:00` and `MARKET_2005_ENABLED=true`. Rebuild config caches and restart long-running processes. Verify `/` redirects to `/2005` at or after the timestamp; `/2004` and legacy item links still open in 2004. Verify Discord login and real character sync in both worlds before announcing market availability.

2004 stores the pre-split sales. 2005 reads them for matching items by game ID, strictly before `MARKET_SPLIT_AT`; no trade rows are duplicated. Post-split sales, active listings, offers, and favorites stay in the selected world.

## Roll back the opening

Set `MARKET_2005_ENABLED=false`, rebuild config caches, and restart long-running processes. Verify `/` serves 2004 and 2005 web/API routes and writes are closed. Keep the split timestamp, schema, catalog, and 2005 trade records; do not run `migrate:rollback` or deploy a pre-world build against the migrated database. To revert the schema before taking any 2005 traffic, restore the pre-migration backup rather than merging the economies.
