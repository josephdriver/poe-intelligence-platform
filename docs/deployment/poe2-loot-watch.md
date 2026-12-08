# PoE 2 Loot Watch: notice a drop before you pick it up

This is a reversible in-game filter preview. It does not inspect the backpack or send a Telegram alert. Use a broad, current PoE 2 filter such as [NeverSink Regular](https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2) as the everyday starting point. The preview here tests a small set of extra, build-agnostic “notice this” cues without hiding other drops.

- **Pink star:** explicitly selected currencies. These are a manually curated watchlist, not live price quotes.
- **Cyan diamond:** unidentified rare at tier 4 or higher. Inspect the rolls. High tier does not establish an item’s sale value.
- **Yellow diamond (opt-in):** unique base types you explicitly choose. Several uniques can share one base; the highlight does not identify which one dropped.
- **Anything else:** stays visible in the standalone preview. No cue does not mean safe to vendor.

A native filter can use base type, rarity and unidentified item tier. Some identified drops also support named-mod conditions; this preview does not attempt to estimate exact rolls or combinations. It cannot evaluate your build, learn what you picked up, or tell whether a rare outside its rules is valuable. Take a photo of a full tooltip only when a flagged or unusual item actually needs a second opinion. Telegram image reading remains a separate slice.

## Try the standalone preview

1. Download [`poe2-loot-watch-preview.filter`](filters/poe2-loot-watch-preview.filter) on the machine that runs PoE 2.
2. Use the game's Item Filter menu and its folder control to put the file in the PoE 2 filter folder. Select this preview separately from your normal filter; you can switch back at any time.
3. Verify there is no “failed to load” message on the installed patch. Check an ordinary item is still visible. Verify pink/cyan cues on qualifying loot when encountered before depending on them. The 1.0 client import and actual drop behaviour are not verified here.

## Generate a narrower optional prefix

```sh
php artisan companion:loot-filter --rare-tier=5 --unique-base="Silk Robe" --prepend > /tmp/poe2-loot-watch-prefix.filter
```

This command generates text only. It does not update your account or install the filter. Put the prefix above a **copy** of an existing compatible filter (not the original). Do not prepend the standalone file; its final unconditional `Show` would bypass the rest of the filter. Prefix matches deliberately take precedence. Pick watched exact base names yourself, check that they exist in your game version, and expect false positives for shared bases. Use the supported authoring tool if your normal filter is subscribed and cannot be locally edited.

Sources: [GGG filter syntax](https://www.pathofexile.com/item-filter/about), [NeverSink PoE 2 source at 1fc5b3a](https://github.com/NeverSinkDev/NeverSink-Filter-for-PoE2/tree/1fc5b3ab99644388263fc991f832d9fac24a1f5d). Generation and formatting are locally tested; no game client or account was used.

## Dynamic, reviewed prefixes

The second slice builds a plan from a bounded game/league/patch manifest: current characters, their explicit build watchlists, and recent GGG hourly market evidence already normalised to Divine Orbs. This is not live ingestion yet. PoE 2 does not expose a documented backpack or private stash feed. Character names and reasons stay in the local review JSON, not the in-game filter file. Do not commit personal manifests.

```sh
php artisan companion:loot-plan /path/to/current-manifest.json > /tmp/proposed-loot-plan.json
php artisan companion:loot-plan /path/to/current-manifest.json --previous=/path/to/last-reviewed-plan.json
php artisan companion:loot-plan /path/to/current-manifest.json --filter-only > /tmp/poe2-watch-prefix.filter
```

The [synthetic fixture](../../tests/fixtures/filters/loot-plan.json) demonstrates the schema and deliberately cannot be exported with `--filter-only`. Its timestamps are frozen in tests. The normal prefix contains only matching Show blocks, with no catch-all or hide. Append an unchanged copy of the everyday filter manually. If you use the static Loot Watch cues too, review rule precedence so no static rule masks a more informative dynamic one.

| Cue | Why it appears |
| --- | --- |
| Gold | Exceptional currency in the reviewed input, at least 10 Divines and 10 observed units. |
| Pink | High-value currency at least 1 Divine, with the same activity floor. |
| Green | Base relevant to at least one active build and within that build’s configured level range. Minimum item level and each matching character are shown in the review. This does not know which rolls landed or whether it beats your equipped item. |
| Orange | Currency at least 20% above its supplied earlier same-scope reference, at least 10 observed units and below the higher buckets. A watch, not an executable flip or guarantee of profit. |

These thresholds are defaults, not a definition of market value. The manifest supplies exact currency base names and already matched same-denomination references; the first slice does not derive them from raw feeds. Non-currency market entries are excluded because a shared base does not establish the exact item or affixes. Market evidence older than six hours produces no dynamic currency cues. Nothing predicts an unidentified rare's value from visible data alone.

The review output explains material changes: new/remove/reclassified rules, changes of game/league/patch, build or character roster changes, or a five-level move since the last reviewed plan (earlier if it changes a target). It provides a stable key for later de-duplicated reminders; small movements within a category don't trigger a notice. The operator command never sends anything or replaces the active filter. Next: generate proposals from real approved inputs, prove game-client syntax and end-to-end replacement on a separate copy, then wire one optional private Telegram reminder per material change.
