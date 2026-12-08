# PoE 2: personal Telegram companion

## Direction

One private Telegram chat for one player. It remembers the league and build for each character and helps me decide what to keep, equip, vendor, list, or craft. Existing market sites supply evidence; the existing Laravel app, dashboard, and Coolify deployment remain useful for ingestion and operations. Do not build a competing market browser, public product, or a budget setup form.

## The experience

1. I say which character and build I’m playing. The bot remembers the build, patch and guide for each character, and can switch when I ask without mixing leagues. It tells me when it last saw my character data and what it cannot see.
2. I play normally. Before I clear my bag, I ask, “Anything here I shouldn’t vendor?” I get a short list with a reason: equip for this build, keep for an alt, hold to price-check, or review manually. A low level requirement and a useful combination of rolls can make an item worth keeping even when it is not a market hit. Missing evidence never means safe to sell or salvage.
3. I can paste an item or send an image and ask follow-ups. A build comparison should use the exact item and cite a guide that matches the patch and build. If the image is unclear, the bot asks for item text rather than guessing.
4. When market history and my holdings make it useful, the bot sends a rare alert. For example: “You own two of this exact variant. A new guide mentions it and recent prices moved. Check current price and quantity before deciding.” A card can show the observation time, current reference versus yesterday, a small chart, and the source link. A mention alone is not evidence of demand. Quote data is not a guaranteed fill.
5. Later I can ask whether to buy an upgrade, craft it, or try a small flip. Compare the cost against currency the bot can actually see, the odds, the cost of a miss, and what buying the result outright would cost. Leave the trade, craft, vendor sale and salvage actions to me. No hard level gate: usefulness depends on gear, materials and evidence.

## First slice: “Anything I shouldn’t vendor?”

A private, read-only Telegram conversation using pasted in-game item text. Paste it directly or prefix it with `/vendor`; asking the plain-language question without an item prompts for text. Start with one deliberately narrow, labelled twink heuristic and a safe no-evidence answer. Do not promise a valuation, general twink coverage, screenshots, or live sync in this slice. No model call or alert is required. Use synthetic items for the first test. The next priority is supported current-character inventory, not expanding the dashboard.

**Tonight’s acceptance:** after connecting the owner’s test chat and deploying the reviewed branch, send a known synthetic keeper and a non-match through Telegram, then try real item text from a current-league character. Verify the reply is private, recognises a plausible keeper, never marks an unmatched item safe to vendor, and clearly says when it is only reading a paste. Separately try a supported character inventory read, move one known item and measure freshness before promising polling or automatic alerts. No ability to read private PoE 2 stash is assumed.

## Handoff between sessions

- **Already in the existing app:** market collectors and evidence, manual holdings, existing authenticated Telegram command handler and previews, production web deployment. The last unattended Codex run still targeted development; live Telegram and production Codex writeback are separate checks.
- **Decided:** single-user Telegram first, “vendor” means selling to the in-game NPC or discarding/salvaging, character context per build and league, read-only advice, no automatic game actions. Preserve existing features but defer further dashboard work.
- **Open:** actual PoE 2 OAuth scope availability, inventory update lag, private stash ingestion or a manual fallback, input formats across clients, explicit alt-build preference, valuation sources, and what merits an unsolicited alert. GGG documents [character equipment and inventory](https://www.pathofexile.com/developer/docs/reference#characters) for the PoE 2 realm; the same reference lists account stashes for PoE 1 only. Access is not yet confirmed on this account.
- **Next session:** record the exact branch and tested revision in `PROGRESS.md`. Capture tests run, outcomes, data source and environment, outstanding decisions, blockers and the single next step. Never store chat IDs, tokens, actual item text, character names or account identifiers in this public repository.
