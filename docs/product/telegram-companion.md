# Path of Exile 1 & 2: personal Telegram companion

## Direction

One private Telegram chat for one player. It remembers the league and build for each character and helps me decide what to keep, equip, vendor, list, or craft. Existing market sites supply evidence; the existing Laravel app, dashboard, and Coolify deployment remain useful for ingestion and operations. Do not build a competing market browser, public product, or a budget setup form.

## One bot, two games

The shared part is the conversation: pre-vendor review, alt keepers, build questions, and eventually affordable currency spreads, volume flips and crafts. The game-specific part is what data is available and how it is interpreted. Keep the game identity explicit and separate market quotes, account snapshots, league wallets, items and build rules by game and league. Never infer that two leagues, currency names, bases or mods are equivalent just because the labels match. Ask for the game when a pasted item is ambiguous; use the selected character's game when known. Keep the existing PoE 2 ingestion running unchanged while preparing the new path.

- **PoE 1:** Develop the private-tab workflow with a synthetic two-tab fixture first. The official [Account Stashes API](https://www.pathofexile.com/developer/docs/reference#stashes) can list and read private personal tabs with approved OAuth and player consent. If no usable authorised client exists, continue with fixtures and deliberate pasted inputs; [new app registration is currently paused](https://www.pathofexile.com/developer/docs#registeringyourapplication). No browser session cookies, public-tab requirement, or unsupported scraping.
- **PoE 2:** Keep the existing pasted-item check independently usable. Verify authorised equipped-gear snapshots. Backpack inventory and private tabs are undocumented for PoE 2; use deliberate captures for loot. Don’t invent complete holdings or infer that an uncaptured item is expendable. See [access research](../research/poe2-inventory-and-stash.md).
- **First PoE 1 acceptance test:** Two synthetic private tabs in the same league, with a low-level alt keeper in one and a duplicate-looking item in the other. A chat review must identify the source tab and snapshot time. Repeat with a same-named PoE 2 item and show that it cannot leak into the PoE 1 result. Handle a missing tab and stale data explicitly. Repeat against one read-only approved account only after access is available.
- **No migration needed for tonight's PoE 2 paste test.** A real PoE 1 test, game-aware ingest and proven sync are upcoming, not shipped.

## The experience

1. I say which character and build I’m playing. The bot remembers the build, patch and guide for each character, and can switch when I ask without mixing leagues. It tells me when it last saw my character data and what it cannot see.
2. I play normally. Before I clear my bag, I ask, “Anything here I shouldn’t vendor?” I get a short list with a reason: equip for this build, keep for an alt, hold to price-check, or review manually. A low level requirement and a useful combination of rolls can make an item worth keeping even when it is not a market hit. Missing evidence never means safe to sell or salvage.
3. I can paste an item or send an image and ask follow-ups. A build comparison should use the exact item and cite a guide that matches the patch and build. If the image is unclear, the bot asks for item text rather than guessing.
4. When market history and my holdings make it useful, the bot sends a rare alert. For example: “You own two of this exact variant. A new guide mentions it and recent prices moved. Check current price and quantity before deciding.” A card can show the observation time, current reference versus yesterday, a small chart, and the source link. A mention alone is not evidence of demand. Quote data is not a guaranteed fill.
5. Later I can ask whether to buy an upgrade, craft it, or try a small flip. Compare the cost against currency the bot can actually see, the odds, the cost of a miss, and what buying the result outright would cost. Leave the trade, craft, vendor sale and salvage actions to me. No hard level gate: usefulness depends on gear, materials and evidence.

## First slice: “Anything I shouldn’t vendor?”

A private, read-only Telegram conversation using pasted in-game item text. Paste it directly or prefix it with `/vendor`; asking the plain-language question without an item prompts for text. Start with one deliberately narrow, labelled twink heuristic and a safe no-evidence answer. Do not promise a valuation, general twink coverage, screenshots, or live sync in this slice. No model call or alert is required. Use synthetic items for the first test. The next priority is supported current-character inventory, not expanding the dashboard.

**Tonight’s acceptance:** after connecting the owner’s test chat and deploying the reviewed branch, send a known synthetic keeper and a non-match through Telegram, then try real item text from a current-league character. Verify the reply is private, recognises a plausible keeper, never marks an unmatched item safe to vendor, and clearly says when it is only reading a paste. Separately test PoE 2 equipment read access if available. Use PoE 1 for the controlled backpack-move timing test; do not infer a PoE 2 backpack or private stash feed.

## Handoff between sessions

- **Already in the existing app:** market collectors and evidence, manual holdings, existing authenticated Telegram command handler and previews, production web deployment. The last unattended Codex run still targeted development; live Telegram and production Codex writeback are separate checks.
- **Decided:** single-user Telegram first for PoE 1 and PoE 2, “vendor” means selling to the in-game NPC or discarding/salvaging, character context per build and league, read-only advice, no automatic game actions. Preserve existing features but defer further dashboard work.
- **Open:** actual OAuth scope availability, PoE 1 inventory update lag, a manual PoE 2 loot fallback, input formats across clients, explicit alt-build preference, valuation sources, and what merits an unsolicited alert. GGG’s [detailed Character type](https://www.pathofexile.com/developer/docs/reference#type-Character) marks backpack inventory as PoE 1 only; PoE 2 supports documented character equipment and skills, not private tabs. Access is not yet confirmed on this account.
- **Next session:** record the exact branch and tested revision in `PROGRESS.md`. Capture tests run, outcomes, data source and environment, outstanding decisions, blockers and the single next step. Never store chat IDs, tokens, actual item text, character names or account identifiers in this public repository.


## Report a bug from Telegram

Conversation is the primary interface. Commands are shortcuts only. The owner can write “this screen is wrong” in plain language and attach several screenshots as one Telegram album. Group by chat and album ID rather than filing one ticket per image; allow a follow-up message to provide expected behaviour. Confirm a single report reference, with a short summary and the affected build if known. Treat images and captions as untrusted evidence, redact secrets and identifying details, keep originals private with limited retention, and never upload raw screenshots to a public PR or issue.

After intake, an authorised cloud coding task can reproduce a normal app bug against isolated fixtures, branch from the current base, make the smallest fix, add a regression test, run required checks, and open a PR. The production app and Telegram bot should not receive broad repository write access or deployment credentials. No production data or live Telegram delivery in tests. If reproduction fails or the report involves authentication, secrets, security, deployment, or destructive data changes, stop for human review rather than attempting an automatic fix or release.

Initial acceptance: one owner message plus three screenshot updates creates one private report; a replay creates no duplicate; a report from another user is rejected; a fake runner receives only sanitised evidence. Next acceptance: a harmless seeded bug gets reproduced, fixed, tested and linked in a PR. Start with one approval on the exact PR before merge; after merge, verify the expected Coolify revision and health before saying it is live. Unattended low-risk landing is a separate future decision requiring explicit scope, branch protections and verified rollback. Passing tests alone are not the live-release policy. No existing deployment or tonight's paste test is changed by this feature.


## Teach the bot what is worth a suggestion

Owner feedback in natural language updates a durable, inspectable preference record, not the underlying market observations or research tools. Attach a reply to its suggestion when possible and distinguish **skip this one** (one candidate), **show me less** (soft strategy preference by relevant game, league or character), **show me more**, and **never proactively suggest this** (hard mute for that scope). Store the owner's reason, scope and date. Ask only if ambiguity matters, such as a one-off complaint versus an ongoing mute. Respond plainly with what changed, and support easy review and undo through conversation.

Discovery still runs. First filter by real evidence and observed affordability; preferences cannot make an unaffordable or unsupported trade eligible. Rank eligible leads by fit and evidence. A soft-downranked method can reappear only if material facts change and the evidence clears a higher bar. Explain the exception (“You usually skip bulk flips; this time you already own the full lot”), with the changed fact and reason. A hard mute has no proactive exception unless the owner changes it. Explicit questions can still browse the underlying discoveries. Keep automated messages sparse and avoid repeatedly overriding feedback because the same price feed repeats.

First memory slice: owner replies to an example recommendation, “Show me fewer bulk flips; they aren’t fun.” Store one strategy preference, lower its next eligible recommendation rank, leave discovery intact, and let “undo that” restore the previous state. Verify that a simple dismissal does not penalise the whole strategy and a hard mute is never pushed; then test an explicit changed-evidence exception for a soft preference. This is planned, not yet implemented. Tonight’s paste-only test stays independent.


## Plan a build and level it in chat

Start from “Give me a couple of fun, easy-to-start builds for the current PoE 1 league” or the equivalent PoE 2 question. Resolve the game, league and patch, then return two distinct options with why each is fun, early gear dependencies, ease of starting from zero, and a link to a current reputable guide. Cite the relevant guide section when giving steps. Creator videos or social posts add context, not substitutes for patch verification or proof that a build is popular. Where popularity is claimed, identify the source and limits of the sample.

Once the owner picks a build, remember it for that character. For a new character, give the first useful skills, quest or vendor unlocks and realistic early gear targets, not an endgame shopping list. When asked what to upgrade in town, use the character level and campaign progress, the known gear and currency, the guide's current milestones, and evidence for likely vendor or drop availability. Say what cannot be verified; never promise vendor stock. If there is no authorised snapshot, use an owner-provided level, act and pasted item text. Later, use fresh inventory observations for high-confidence keep alerts based on the selected build, with the last-seen time and a manual fallback.

**Offline first slice:** Two game-specific league fixtures with a curated source for each option. In a simulated owner conversation, ask for starter builds, select one, then ask for the next upgrade at a supplied level and act. Verify game/patch isolation, source links, and an honest answer for missing or stale data. No account or paid model is needed to test that contract. Public guide-backed recommendations can be researched manually for tonight; the live conversational planner is not shipped.


## Compare dropped gear in Path of Building

Both community forks expose a headless wrapper: [PoE 1](https://github.com/PathOfBuildingCommunity/PathOfBuilding/blob/dev/src/HeadlessWrapper.lua), [PoE 2](https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2/blob/dev/src/HeadlessWrapper.lua). This is a plausible integration path, not a supported remote API or proof of server-side parity. Prototype both in isolated runners pinned to the appropriate game patch/build-engine revision. Keep user exports and item text private; accept bounded data inputs, not executable instructions. Do not let untrusted input choose runtime, source, paths or URLs.

For each comparison, take an explicit current character snapshot or private user-supplied PoB export. Keep skill, gear elsewhere, tree, gems, configuration and enemy assumptions identical. Evaluate the baseline and one candidate item in the intended slot. Show which skill and assumptions produced the DPS change, plus meaningful trade-offs such as resistances, life and whether the character can equip it. Unknown modifiers, stale snapshots or an unverifiable baseline yield a qualified comparison or no numeric claim, not a guessed percentage. Start with one fixture per game and match the output to the same pinned desktop version before trusting recommendations or automatic alerts.

The chat supports several characters in the current league per game. Match names within the selected game and current league only. Use an exact or unique clear match; ask before using a fuzzy match that could refer to more than one character. Echo the resolved character in gear comparisons. Older leagues are out of default scope.

## Notice unfamiliar valuable drops without photographing everything

Prioritise native PoE 2 drop cues over waiting for a backpack API. A current full loot filter is the default. Our [Loot Watch preview](../deployment/poe2-loot-watch.md) is a small, show-only test for cross-build currencies and high-tier unidentified rares. A cue is a reason to look, not a valuation, and no cue is not an all-clear. Keep the phone photo workflow for selective tooltip review and keep deeper pricing and crafting separate. Do not promise automatic pickup or Telegram events: the native filter alerts in game, not in the bot. No continuous screen, clipboard or game-state capture.

### Dynamic filter direction

Layer a reviewed, non-hiding prefix over the player's full filter. Track eligible bases across all active current-league characters and separate build need from premium liquid currency, general value and trend watches. No “god-tier” promise for unknown rare affixes or shared unique bases. Keep the standout sound for reliable signals and use tooltip inspection for ambiguous cases. Send an optional deduplicated Telegram refresh note only when a change matters, with a short added/removed rundown; the owner reviews and replaces the filter. See [dynamic plan instructions](../deployment/poe2-loot-watch.md#dynamic-reviewed-prefixes). A future Linux/Bazzite helper should be an explicitly user-triggered capture, not live private PoE 2 tab access.

## First PoE 1 character play test

This companion is a private tool for one owner. Keep the first play test small enough to use in a session. Two hand-checked guides, manual progress updates and one item target per character are sufficient. Production-grade infrastructure can wait for a demonstrated need.

1. Say **Help me choose a build in PoE 1**. Compare the two play styles, react with a preference, then say **Pick RF Chieftain** or **Pick Cyclone Slayer**. The roadmap appears before the bot asks for a character name. Popularity stays unknown until there is a dated league sample.
2. Say **My character is NAME**, then **Act 4, level 38, still using my levelling skill**. Ask **What’s next?** later. Use **Switch to character NAME** for another saved character and **starting maps** after the campaign.
3. Ask **Show my loot filter**. Prepend the Show block to a copy of the usual PoE 1 filter and select the copy manually. Inspect a Ruby Ring for RF or an Iron Ring for Cyclone. Paste one copied tooltip. **Keeping for later** preserves the target. **Equipped it** advances the advice and explains why to remove the old cue. Test the matching base and an unrelated drop in the game client.
4. For an outside request, e.g. **I want minions**, the owner can say **look further**. The operator reads the current request with `php artisan companion:poe1-guide-review` and records a dated guide link and fit, or why none fit, with `--reply`. Ask **any update?** for the result. The first version supports one request during the current shortlist conversation.
5. Run `php artisan companion:poe1-leagues` for public league metadata and ask **Which PoE 1 leagues are active?** to see the last capture time. With authorised GGG character access, the operator can run `php artisan companion:character-probe poe1 Covens NAME --user-agent="REGISTERED USER AGENT" --save-level`. The token is entered at the hidden terminal prompt. The optional capture stores only the returned level and retrieval time for that named profile. Manual updates remain available throughout.

The PoE 1 shortlist uses local sentence embeddings to interpret English play-style preferences and questions about gearing, bosses, skill switches and popularity. Replies use the checked guide notes. After a recommendation, “let’s try that one” selects it and “the other one” in a selection refers to the other starter. During character setup the owner can supply a name directly. The bot also accepts first-person progress reports with an act or level and a current skill. Unknown questions can require clarification.

The owner can describe a play style, for example “I feel like playing cheap bow totems”, or ask to find a guide for a skill or class by name. With permission the bot reads up to three pages of PoE Vault’s public PoE 1 build index. It ranks title and tag matches, checks candidate headings for the configured league and patch, and replies with the source link, reason and check date. The owner’s wording stays on the VPS. A missing match or unavailable source leaves a request for manual review. A discovered guide can be saved to a character without adding it to the repository. Its detailed progression lives on the publisher’s page until individual milestones or gear targets are checked.

### Private play-test scope

Optimise for one owner using Telegram between play sessions. A manual import, a reported milestone or a one-shot capture is enough to test a decision. Keep character scopes, privacy and evidence checks intact. Extra operational infrastructure can wait until a play test demonstrates the need.

A guide can supply the campaign pathway while a private Path of Building export supplies the baseline for a different ring, gem level or reachable passive route. Ask “done for tonight” and “where was I?” to carry the outstanding decision into the next session. For pickup cues, ask “what changed in my filter?”, review the reasons, say “accept my filter”, then request `/filter file` for PoE 1. Prepend the Show-only rules to a copy of the everyday filter and reload that copy manually. PoE 2 provides a separate patch-scoped preview.
