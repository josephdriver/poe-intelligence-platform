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
