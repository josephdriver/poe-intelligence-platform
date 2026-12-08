# Release handoff · 6 December 2026 (Brisbane)

**Five integrations.** Tested application revision `cdb73ff` locally on PHP 8.5.12 with SQLite and Node 24. The 55 PHP tests (341 assertions), TypeScript and production asset build passed. Both new migrations were applied locally. The development database now has a source-linked BlazeworksTV guide reference and 15 Zizaran uploads. Open [local Build Watch](http://127.0.0.1:8781/build-watch). Local configuration selects Forbidden Rites and Zizaran. Run `php artisan community:youtube` for upload discovery, `php artisan research:passages` for extraction, and `php artisan alerts:guide-changes --preview` to inspect notices. See [integration acceptance evidence](docs/research/API_CAPABILITIES.md) and [production handoff](docs/deployment/coolify.md). Live bot delivery, a permitted real transcript, remote model usage and unattended production review still need external inputs. Backups are deferred for this milestone.

**Integration release.** Coolify deployed application revision `cdb73ffe5aae5618760dd743e9280fb248db2193` on 6 December 2026. Both [GitHub Actions jobs](https://github.com/josephdriver/poe-intelligence-platform/actions/runs/47607915062) passed. The production upload collector imported 15 public videos. Production guide evidence references quote 1814. Authenticated [Build Watch](https://poe.apps.wattlewire.com/build-watch) returned 200 and contained the real guide excerpt and video. Both heartbeats were recent. Public health returned 200, anonymous operations and research inbox returned 401. The scheduled channel is Zizaran. A successful unattended Codex review and live Telegram delivery remain pending.

**Earlier production release.** Coolify deployed `6de87e0cbe3522d6ba48ccef5811fabced95bcab` on 6 December (Brisbane). The exact revision passed GitHub Actions. Production PostgreSQL had 27 migrations, 499 GGG quotes for Forbidden Rites through 5 December 22:00 UTC, zero trades and zero reviews. Scheduler and worker heartbeats were recent. The inventory and cursor survived a web-only restart and matched an isolated PostgreSQL restore. HTTPS /up returned 200 and anonymous /operations returned 401. After correcting a malformed verifier and redeploying, the Keychain owner login returned 200 for /observatory and /operations, and the home page redirected to the observed dashboard. The authenticated operations page showed both recent heartbeats. One collection attempt at 22:20 UTC was recorded as failed after two successful imports. Off-host backup storage, Telegram delivery and production Codex writeback remain outstanding.

**Research update.** Commit `1cd83f6` adds ordered-entry comparison on observed opportunities. The local suite passed 49 tests and 287 assertions. TypeScript and Vite passed. GitHub Actions passed the SQLite/browser and PostgreSQL/race jobs on the same commit. Decision-time budget and expiry constrain prospective entry. Historical wallet limits remain unknown. The 24- and 72-hour results use a strictly later exit and compare with holding the same starting currency.

**Local replay.** A bounded import of 98 completed GGG hours for Forbidden Rites stored 23,116 official quotes through 2026-12-05 21:00 UTC, 538 retrospective signals and 1,346 paper evaluations. Fixture quotes stayed at 772 and trades at zero.

**Inspectable example.** Local opportunity 17 (Orb of Alchemy, Forbidden Rites, GGG hourly, Exalted Orb) has an ordered entry reference of 0.4123 Ex and later exit reference of 1.4375 Ex. Holding the starting currency retains 0.4123 Ex. Both windows show the same closed paper position. The budget was unrecorded for this historical replay. Actual quantity, fees and fills remain unknown. Open <http://127.0.0.1:8781/opportunities/17> in this checkout. IDs on other installations follow their own imports.

**Local MVP verified at `8793835e84dc8b23cb828772fdfec1eee9fa80dc`.** PHP 8.5.12, Node 24.22.2, 47 PHP tests and 275 assertions passed. TypeScript and Vite passed. Two Chromium journeys covered evidence, reservation, release, buy, sale and performance. Before the journey, an HTTP request created a session in the disposable database. Its trade count went from zero to two. The development database retained zero trades, 772 fixture quotes, 13 signals, 33 evaluations and zero Codex reviews. A separate unseeded database returned 200 for /observatory, /markets and /queue and displayed the missing-snapshots message.

**Local use.** From this checkout run `php artisan serve --host=127.0.0.1 --port=8781` and open <http://127.0.0.1:8781>. The development web server runs on loopback. The README has fresh-install commands. Before historical replay, four demo Telegram previews rendered with credentials absent. Live delivery, old scheduler ownership and production Codex writeback require separate verification.

**Disposable browser verification.** From the repository root, in a separate terminal session:

```sh
export POE_TEST_DIR="$(mktemp -d)"
export DB_DATABASE="$POE_TEST_DIR/browser.sqlite"
touch "$DB_DATABASE"
php artisan migrate --seed
(cd public && exec php -S 127.0.0.1:18784 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) &
POE_TEST_PID=$!
curl -fsS http://127.0.0.1:18784/observatory > /dev/null
sqlite3 "$DB_DATABASE" 'select count(*) from sessions; select count(*) from trades;'
# Expect at least one session and zero trades before continuing.
DISPOSABLE_DEMO=1 TEST_URL=http://127.0.0.1:18784 npx playwright test --workers=1
sqlite3 "$DB_DATABASE" 'select count(*) from trades;' # expect 2
kill "$POE_TEST_PID"
unset DB_DATABASE
```

**Production preflight.** Coolify has a separate PoE Intelligence project and production Compose resource on the sole configured Root Team server. Wattlewire Launch had no servers. At preflight there were 2 cores, 1.3 GiB available RAM and 60 GiB free disk. Wildcard DNS resolved, and there was no matching hostname in existing container labels or dynamic proxy files. Production-mode localhost checks with an empty owner hash returned 401 for /, /demo and /operations, and 200 for /up.

**Production checks.** Run these commands in its app container:

```sh
php artisan migrate --force
php artisan migrate:status
php artisan market:ingest
php artisan tinker --execute='dump(DB::table("quotes")->where("source","ggg-hourly")->selectRaw("league, count(*) as total, max(observed_at) as latest")->groupBy("league")->get()->all());'
php artisan tinker --execute='dump(app(App\Economy\Operations::class)->snapshot()["components"]);'
php artisan research:inbox
```

For ongoing recovery checks follow `docs/deployment/recovery.md`. The next recovery task is a scheduled encrypted backup to an owner-controlled off-host destination. Keep Telegram delivery disabled until ownership of the old scheduler is known.

**Data and automation.** The original cloud container was absent from the local Docker inventory. Its SQLite database and automation definition were unavailable here. The last documented three-hour job targets `docker exec poe-terminal-dev php artisan research:inbox` and writes reviews there. The historical handoff reported 178 reviews across 177 signals, zero linked community citations, zero real trades and 290 target touches from 299 completed prospective 24-hour paths. Those counts belong to the cloud database. Production starts with separate storage. No history transfer or alert cutover has been performed.

## Historical cloud work

# Development checkpoint · 2026-12-02

## Completed milestones and current work
Milestone 1 passes on two observed market sources and a separately labelled seeded fixture. The community, manual execution, paper trading, advanced strategy and production milestones have working vertical slices. Current acceptance work is prospective validation with independent future observations and personal play outcomes. ROADMAP.md tracks the gaps.

## Working functionality
- The home page opens the observed dashboard after the first import. /demo always uses its fixed synthetic clock, 772 quotes and separate wallet.
- /markets searches by name or upstream identifier and maintains per-market watchlists. /observatory charts historical prices, compares denominations in the same hour, ranks research leads, filters candidates and reconciles capital.
- /opportunities/{id} preserves evidence, strategy version, instructions and paper outcomes. /queue shows reservations and open positions. Cash limits, same-item suppression and confirmed fills share a locked single-owner ledger. /stash records existing inventory, partial sales and premium/volume reviews.
- /intelligence preserves published evidence and supports multiple attributed sources per signal. /farming ranks accessible content after three measured runs. /operations reports provider runs, worker and scheduler heartbeats, failed jobs and daily model usage.
- Manual regular Liquid Emotion reforging comparisons use both legs of one official hour. Currency conversion scenarios account for slippage, whole units and historical capacity. Gold, available depth and net profit are unknown.
- Paper evaluation scores every decision with a complete subsequent hourly path, including unseen, dismissed and expired decisions. Decisions made mid-hour use the first fully subsequent hour as reference. Retrospective and prospective records remain separate.
- Telegram callbacks, suppression, quiet hours, daily summaries and previews work against test transport. AI is optional. Structured evidence validation, content deduplication, token accounting and budget reservations have automated coverage.

## Verified integrations and validation
- GGG’s official hourly endpoint returned trade quantities for both sides of currency pairs, including current and historical leagues. The live database has 26 Forbidden Rites hours and 6,026 Exalted-denominated GGG quotes in the original test window.
- The poe.ninja Currency overview returned 51 current Forbidden Rites quotes. A hash-checked Scout community archive imported 446 historical quotes. The pinned Path of Building dataset supplied 448 currency names.
- GitHub discovery collected ten releases and five recent merged planner changes. No current market candidate with corroborating real community evidence appeared in this sample.
- SQLite and PostgreSQL tests, a competing-reservation and double-fill PostgreSQL race, TypeScript checking, Vite production build, and two Chromium journeys passed. Disposable browser database had zero trades before and two after the manual journey. The observed workspace had no trade entries. Five observed pages rendered without horizontal overflow at 390 and 1440 pixels. See docs/screenshots for screenshots.
- Private Compose verification challenged unauthenticated requests, served the authenticated owner, and restored a PostgreSQL dump into an isolated database. Public production deployment requires owner approval.

## Outstanding blockers and next tasks
1. Prospectively collect new hourly observations and compare performance by league, decision time, strategy and horizon. Completed past hours cannot establish prospective success. Avoid calibrating and scoring thresholds on the same window.
2. Verify real personal capital and progression by configuring /observatory and /farming. Record actual holdings or fills only after the owner confirms them. Personally measured farming rates require a run history.
3. Verify optional YouTube, Telegram and AI against owner-approved credentials or a configured local model. Default extraction and local previews are usable. Continue collecting source-linked future market evidence.
4. Off-host recovery, uptime and resource consumption under long-lived production workloads require owner-approved infrastructure. The Cloud checkout runs on localhost; the observed environment has no HTTP preview port or SSH portal configured.

## Resume
Fresh install and private Compose commands are in README.md and docs/deployment/coolify.md. In this Cloud checkout:
```sh
cd /workspace/poe-intelligence-platform
docker start poe-terminal-dev poe-market-scheduler poe-market-worker
docker exec -w /app poe-terminal-dev php artisan migrate --force
docker exec -w /app poe-terminal-dev php artisan schedule:list
docker exec -w /app poe-terminal-dev php artisan market:ingest
docker exec -w /app poe-terminal-dev php artisan community:discover
docker exec -w /app poe-terminal-dev php artisan community:analyse
docker exec -w /app poe-terminal-dev php artisan paper:evaluate
docker exec -w /app poe-terminal-dev php artisan test
npx tsc --noEmit && npm run build
```
For browser tests, point TEST_URL at a separately seeded disposable server and set DISPOSABLE_DEMO=1. Run `npx playwright test --workers=1`. The cloud app currently binds to 127.0.0.1:8781. On a local install open http://127.0.0.1:8781 after starting the development server.

## Reproducible research result
The July backfill completed with 114,082 GGG quotes across 200 consecutive Runes of Aldur hours and 8,844 retrospective decisions. Of 469 complete seven-day paths, 437 touched their historical target. See docs/strategies/evaluation.md for all five horizons and sample limitations. A separate calculation checked one seven-day outcome directly against 169 stored prices. No real trades were recorded. The final application suite passed 31 tests and 163 assertions on each database.

Observed wallet preferences now persist ranking order (capital, turnover, freshness or historical gap), a minimum traded-unit threshold, community corroboration preference and a concentration limit enforced on every reservation. Historical replay candidates carry an explicit dashboard label and are excluded from scheduled Telegram alerts. Existing wallets preserve prior limits; the new-wallet form suggests 25% maximum cash per entry. An unfunded wallet still receives no observed alerts.

## Daily research for short play sessions
/daily screens all locally captured commodities quoted against the selected reference. A candidate requires trades in at least eight hours in each of two consecutive 12-hour windows. Quieter-half turnover ranks the shortlist. The form checks the owner's prospective bulk round trip against entered prices, quantity and costs. Actual fill odds, opposing directional order flow and gold costs remain unknown. The conversion graph captured 783 different traded pairs in the 22:00 UTC Forbidden Rites digest. Earlier hours can have partial coverage.

The unique collector stored 716 real valuations across eight categories. /daily screens comparable variants for price drops after accumulating observations 18–30 hours apart. A first snapshot supplies current valuations only. Use `php artisan migrate --force` and `php artisan market:uniques`; NINJA_ENABLED schedules collection every six hours. Existing /observatory, /stash, /farming and /intelligence flows remain available. PHPUnit passed 33 tests (173 assertions), TypeScript and Vite passed, and Chromium checked /daily at 390 and 1440 pixels.

## Drop-based planning
Markets and Stash now link to a planner that starts with a specific item and actual quantity. Owned lot plans respect remaining stock and personal reserves. Fresh GGG pairs can support a two-leg comparison in the same exit currency; every leg must fit the reported traded quantity. Fresh regular Liquid Emotion recipes show the number of crafts, leftovers and opportunity cost against selling the inputs. The owner confirms bench access. Gear uses comparable listing estimates; rare gear without a supported valuation remains outside coverage. Fresh opportunities can be filtered by already-confirmed currency, upgrade reserve and wallet limits. The planner does not book a sale or change holdings. The SQLite suite passed 35 tests and 189 assertions.

## Build-linked investment research and play-night brief
/build-watch correlates current-league required-item guide references across authors and publishers with exact market variants. Increasing guide coverage and stable prices or established coverage plus a pullback can produce a research lead. Owned items with broad coverage and rising prices can trigger a sale review. Predictions retain the source evidence and detection quote and are rechecked after 24 hours within the provider's observation window. Telegram session delivery is budgeted, quiet-hour aware and deduplicated per local play date; preview requires no token. No nights, timezone, cash balance or Telegram destination have been assumed.

Resume with `php artisan migrate --force`, `php artisan guides:discover`, `php artisan guides:evaluate`, and `php artisan alerts:session --preview`. Configure an expressly permitted publisher feed or use the manual reference form/import. Network access to Maxroll and Icy Veins was denied and the requested grant was not approved. No live guide, popularity claim or publisher feed endpoint was fabricated. No real Telegram message was sent.

Verified 38 application tests with 214 assertions, TypeScript checks, Vite build, and HTTP 200 without horizontal overflow at 390 and 1440 pixels. Feed tests cover discovery, six-hour cooldown, withdrawal of revised item requirements, corroboration, retained paper evidence, wallet caps and duplicate Telegram delivery through a simulated transport.

Build predictions now also record 72-hour movement, which spans a typical gap between play nights. The history view preserves the cited evidence even if a later guide update withdraws the dependency. The two horizons are evaluated independently, including losses and missing observations.

## Price acquisition cadence · 3 December 2026
The prior GGG timer collected the 23:00 UTC digest at 23:50. A successful boundary check now schedules the next eligible check for five minutes past the next UTC hour. Backlog pages retain their five-minute spacing. The active Cloud scheduler lists currency checks every ten minutes and one rotating unique category every two minutes (sixteen minutes per category). Health distinguishes unchanged checks from new snapshots. Guide paper evaluation and owner notification schedules are separate. Verify with `php artisan schedule:list`, `php artisan test` and /operations.

## Telegram-first workflow
Owner-only private webhook commands now support the session shortlist, evidence, queue, release, dismiss, stash lookup, read-only listing drafts and recording completed manual trades. Received Telegram update IDs make ledger writes replay-safe. Web and chat share the stash sale transaction and one-unit position ledger. Market alerts include official verification and dashboard links; build briefs include guide citations. Listing execution remains manual. Slack integration and live bot verification are outstanding; no messages were sent to an external chat during verification.

## Practice character · 2026-12-03

Added a read-only six-lot stash exercise at /practice and a JSON report via `php artisan practice:evaluate`. The level 72 bow Ranger, starting cash, holdings and effort threshold are synthetic. A public stash crop supplied an item example. An individual stash with verified Forbidden Rites provenance remains outstanding (see docs/research/API_CAPABILITIES.md).

First run on the official Forbidden Rites hour ending after 2026-12-02 23:00 UTC: one Orb of Annulment marked at 85.31 Ex, with historical whole-unit comparisons of 85 Ex direct or 97 Ex through three Chaos Orbs. These are completed-hour ratios. Both bids, fees and depth require an in-game check. Six surplus Diluted Liquid Ire had a combined mark of 0.43 Ex and the two-batch reforge advantage was just 0.24 Ex before costs. The practice character defers that action. Four waystones remain reserved, and the rare bow requires roll comparison. The assumed 35 Ex starting cash leaves 15 Ex after the upgrade reserve and caps one entry at 5 Ex. Possible sale proceeds do not enter the budget.

Resume with `php artisan practice:evaluate`, then open /practice. The result moves with newly ingested hours. The saved example is in docs/screenshots/practice-stash.png. Next evaluate the same held stack at consecutive future play sessions and compare waiting with a manual sale. Same-hour route advantages need independent follow-up before weighting their usefulness for alerts.

Verification for this checkpoint: 44 PHP tests passed (257 assertions), TypeScript and Vite passed, and Chromium opened all six holdings from the stash navigation with no horizontal overflow at 390 pixels.

### Fixed-route evening comparison · 2026-12-03

The practice page and JSON report now compare one Orb of Annulment exchanged directly into Exalted Orbs or through Chaos Orbs. The originally observed league, route and quantity are fixed. At 23:00 UTC the direct / two-leg results were 52 / 67 Ex on November 30, 76 / 66 Ex on December 1 and 85 / 97 Ex on December 2. First prospective 24-hour checkpoint is December 3 at 23:00 UTC, followed by 48 and 72 hours. Revisiting the page after scheduled ingestion evaluates these checkpoints. Missing exact-hour data stays unknown. Notification settings have not been tuned from this sample.

Run `php artisan practice:evaluate` to see all checkpoints. To recover a missed hour, run `php artisan market:replay START 1 "Forbidden Rites" Metadata/Items/Currency/CurrencyAddModToRare` with START equal to the Unix timestamp for the hour beginning at 22:00 UTC on that date.

Verification: 45 PHP tests passed (264 assertions), TypeScript and Vite passed, and Chromium rendered all six checkpoints at a 390-pixel viewport.

On December 3 the official GGG API index was rechecked through the web connector. The dated stash and listing findings are saved in docs/research/API_CAPABILITIES.md for offline use. Following the host grant, the project shell fetched the official reference directly and verified its stash sections. The local snapshot path and digest are recorded alongside the findings.

## Community evidence extraction · 2026-12-03

New community evidence records whether a validated model response or deterministic item-name matching supplied its excerpt. Both the intelligence feed and the opportunity detail expose this provenance. Legacy rows retain unknown provenance. Exact name matching prefers the full variant, checks word boundaries and retains nearby context, including qualifications before the item name. Prices, turnover, swap proceeds and paper outcomes continue to come from observed data and arithmetic.

At about 05:00 UTC the local database had no recorded model extractions. Fifteen Forbidden Rites signals detected prospectively had a completed one-hour evaluation and six touched their target. These observations do not establish fills, net returns or a sample covering the owner's longer play intervals. Continue collecting 24- and 72-hour outcomes and validating source evidence. To resume after pulling, run `php artisan migrate --force` and open /intelligence. Verification covers overlapping names, deterministic fallback and model provenance using a test transport.

## Subscription-side research workflow · 2026-12-03

Added a local CLI research inbox and validated review import. Numbers come from the app. Excerpts and classifications are qualitative. The app owns alert selection, sizing, expiry, suppression and delivery. Reviewed three observed opportunities at 05:00 UTC. None had a linked community source. Greater Orb of Augmentation had a price of 0.1115 Ex versus a prior-day median of 0.1973 Ex and strategy reference of 0.3101 Ex. Added a baseline check to the opportunity. No trade or external notification was sent.

A three-hour Codex task was created with this thread's cloud environment. Direct reading and writing through the running app were verified. First unattended access and live Telegram delivery remain unverified. The scheduler's manual run-now action returned 404 before invocation. Resume with `docker exec poe-terminal-dev php artisan research:inbox`. After a fresh checkout run migrations before accessing research notes. 47 PHP tests passed (275 assertions), TypeScript passed and Vite built. Next measure whether reviewed opportunities retain their advantage at subsequent play sessions.

## Telegram companion prototype · 8 December 2026 (Brisbane)

The [product direction and session handoff](docs/product/telegram-companion.md) supersede dashboard-first feature priorities. This isolated branch adds the owner-only Telegram pre-vendor path using copied item text. It only flags potential low-level movement-speed boot keepers. The heuristic is provisional and explicitly does not clear other gear for vendor sale or salvage. Existing market ingest, reviews, wallet and scheduler are untouched. No deployment, game account connection or Telegram delivery was attempted.

Verified locally with PHP 8.4.28 and SQLite: 56 PHP tests and 352 assertions passed, including the simulated Telegram webhook; TypeScript and Vite build passed with Node 24.22.3. No live data was used.
Next: run the synthetic owner/unmatched checks through the private Telegram chat after approval and a safe deployment target are available. Then test one real item paste and measure supported current-league inventory freshness by moving a known item. Keep private stash access, per-character build profiles, images, price charts, and opt-in alerts open until demonstrated; see the direction doc.

## Offline companion slices · 8 December 2026 (Brisbane)

- **Feedback:** The private Telegram handler accepts limited natural-language phrases to downrank, prioritise, mute, list and undo preferences for discount and guide-mention strategies. Records are game-scoped; the existing PoE 2 economy selection applies them without changing discovery. Muted and downranked market strategies are left out of scheduled pushes for now; on-demand discovery retains them. Material-change exceptions, free-form intent understanding, finer scopes and guide-only alerts are not part of this slice.
- **PoE 1:** The read-only stash adapter can list and fetch up to four selected top-level tabs using a caller-supplied authorised OAuth token. Synthetic HTTP tests cover two identically named item types in separate tabs, explicit missing coverage, and stopping after a rate limit. No credentials are stored or requested by it. No private data, real OAuth grant, chat integration, PoE 1 economy ingest or PoE 2 stash access was tested.
- **Bug intake:** A default-off Telegram webhook path groups album metadata, issues one private reference, deduplicates updates, and expires metadata after a day. It keeps no images, filenames, raw Telegram IDs or captions. No agent, screenshot retrieval or repair workflow is connected. The approved owner and secret checks still apply.
- **Verification:** PHP 8.4.28 with disposable SQLite, 63 tests / 415 assertions, including fake HTTP and webhook tests. TypeScript and Vite production build passed with Node 24. No live service or game account touched.
- **Next:** Validate the paste-only pre-vendor path in an approved isolated Coolify / Telegram target. Then verify whether an existing approved OAuth client has the PoE 1 stash or PoE 2 character scope. Add exact inventory validation and game-specific economy sources after verifying scope and source coverage. Keep image intake disabled until private evidence handling is ready. Core product decisions: [Telegram companion](docs/product/telegram-companion.md).

## Conversational starter planner · 8 December 2026 (Brisbane)

The isolated branch now handles a small source-linked starter conversation in the private Telegram webhook. Ask for starter builds for PoE 1 or PoE 2, choose by exact build and character name, then ask for a first campaign step with that character’s game, level and act. The catalog has two curated options per game: RF Chieftain and Cyclone Slayer for Covens of Umbra (3.30); Plant Oracle and Grenade Gemling for Forbidden Rites (0.5.5). It refuses to substitute the old PoE 2 catalog when that launch window closes, and will need a verified 1.0 catalog. The recorded selection is scoped to game, league and exact character; a unique close name prompts confirmation rather than silently using it. No screenshot inference, live character data, vendor stock, or automatic guide updating is implied.

Verified locally with the owner webhook and a frozen clock: 64 PHP tests / 444 assertions, including multiple characters, identical names across games, and the league cutover. TypeScript and Vite passed. Tests use disposable data; Telegram and Coolify are untouched.

### Path of Building feasibility

A cloud Linux smoke test ran both pinned headless engines and calculated a real Fireball DPS/life trade-off for a synthetic one-slot ring swap. See [versions, outputs and fixture](docs/research/headless-pob.md). PoE 2 loaded a 0.5 tree and emitted missing-node warnings; 1.0 and desktop parity remain unverified. No live account or service was touched.

## Character snapshot probe · 8 December 2026 (Brisbane)

The one-shot reader validates the game route, exact character and league before returning any data. PoE 1 can read a returned backpack and compare two controlled snapshots; PoE 2 returns equipped gear and skills, never a fabricated empty bag. The generic Get Character description mentions inventory, but the detailed schema explicitly reserves backpack inventory for PoE 1. Retrieval time is labelled separately from unknown server observation time. The optional interactive count-only probe does not persist tokens or private item text, retry, or schedule collection. See [operator notes and scope](docs/research/poe2-inventory-and-stash.md). Offline PHP 8.4.28/SQLite suite: 68 tests and 464 assertions; TypeScript and Vite passed. No live OAuth, Telegram or Coolify calls, merges or deployments.

## PoE 2 pickup-time Loot Watch · 8 December 2026 (Brisbane)

Added a standalone, show-only preview and an optional filter-prefix generator. The preview highlights selected currencies and unidentified rares at tier 4+ without installing anything or hiding unmarked items. Optional unique-base cues identify the base only. Verified against the publisher’s syntax and the pinned NeverSink PoE 2 filter examples, plus 72 local PHP tests / 478 assertions, TypeScript and Vite. Client import and 1.0 behaviour remain unverified. [Preview and instructions](docs/deployment/poe2-loot-watch.md). Photo-based gear assessment, automatic inventory observation and Telegram delivery are separate and remain unverified.

## Dynamic Loot Watch proposals · 8 December 2026 (Brisbane)

The offline plan generator merges current-league build targets from multiple characters with timestamped, same-scope currency evidence. It previews gold, pink, green and orange cues; filters low-activity, stale and non-precise market input; compares a prior reviewed snapshot and explains refresh reasons. It does not read live inputs, install or publish a filter, or send Telegram notices. The generated prefix has no Hide or catch-all and synthetic market plans cannot be exported directly. 76 local PHP tests / 504 assertions and TypeScript/Vite passed. [Usage and next checks](docs/deployment/poe2-loot-watch.md#dynamic-reviewed-prefixes).

## Private Telegram tooltip photo check · 8 December 2026 (Brisbane)

Added a default-off, owner-only check for one cropped English tooltip photo, with no paid AI dependency. It flags only an explicitly visible low-level movement-speed boot and asks for manual verification; unclear or unmatched photos do not establish value or that anyone should vendor the item. Images and OCR are held in memory, while the existing receipt deduplicates Telegram deliveries. No albums, stash scan, game actions, or live integration in this slice. [Isolated Coolify smoke test](docs/deployment/coolify.md#private-test-one-item-photo).

Verification: 80 PHP tests / 544 assertions on disposable SQLite, TypeScript and Vite passed. The app also ran local Tesseract against a synthetic tooltip with mocked Telegram transport, reading level 12 and 20% movement speed. No live Telegram or Coolify calls.

## Coolify staging smoke test · 8 December 2026 (Brisbane)

Deployed `telegram-pre-vendor` at `36b938dd5bba3f04175edcfb9774398bdfe6d18c` to **PoE Telegram Staging** on Coolify v4.7.10. Coolify labels this separate project's environment `production`. The web resource uses the repository Dockerfile, Apache port 80 and a private PostgreSQL 17 database. The post-deployment command is `php artisan migrate --force`. Verified the database host and the presence of `callback_receipts` from the running application. External HTTPS checks returned 200 for `/up` and 401 for anonymous dashboard access.

Staging runs only the web process and database. Its Coolify Scheduled Tasks list was empty. Market pulls, Ninja pulls, scheduled Telegram sends and the daily digest are disabled. Production resources, production webhook and scheduled jobs were untouched.

Paired one private chat with the dedicated bot, verified bot identity and registered its secret-protected staging webhook. Telegram returned the expected callback URL. Staging recorded one accepted private message, and the owner confirmed the expected paste prompt on the phone.

After the text check, enabled `TELEGRAM_VENDOR_PHOTOS_ENABLED` in staging and redeployed the same revision. Verified Laravel reads the flag as true and Tesseract lists English in the running container. The owner sent an internet-sourced screenshot of level-70 body armour and confirmed the private fallback reply asking for pasted text. This verifies the live photo handler and fallback delivery. The same reply covers download, image validation, OCR and item-rule failures, so the cause for this photo is unknown. A positive keeper result on real gear remains unverified. The next recognition check is an identified base ending in Boots, requiring level 1–20, with at least 15% increased movement speed.

The owner also reported the fallback on a public PoEDB boots card that meets the rule. Reproduced a header recognition failure with the original JPEG and Debian Bookworm English Tesseract. Single-block segmentation read decorations as letters alongside the base name. Single-column segmentation identified the base, and the title contained a curly apostrophe. The revised handler retries a missing header only after it has read qualifying stats, and requires the second pass to agree on both numbers. On local PHP 8.5.12 and Tesseract 5.5.5, the application returned level 16 and 20% for both the public JPEG and a JPEG recompression with fake Telegram transport. Disposable SQLite passed 81 tests / 548 assertions. TypeScript and Vite passed.

Coolify finished deploying `0f09e9f157a57dc03632a10ca3aeefd5215c4680` to the staging web resource. In the replacement container, replayed the original public JPEG in memory through the application handler with simulated Telegram file retrieval and real Tesseract. It returned “Possible alt keeper” with level 16 and 20% increased movement speed. A fresh phone-side photo message will exercise Telegram's own image encoding and delivery.

The owner still saw the fallback on their next upload after the fix. With separate owner approval, the staging bot sent the public test JPEG once to the paired chat. Telegram supplied three sizes. The deployed handler selected the 659 × 367 copy and retrieved all 35,810 bytes through the live Bot API. In a loopback request to the staging Apache webhook using the real photo references, the reply contained level 16 and 20% movement speed. The temporary diagnostic reference and loopback receipt were cleared. The original phone upload was not retained, and its failure remains unexplained. Compare the saved copy of that failed Telegram photo if the owner supplies it.

The owner supplied a 1536 × 855 WebP copy for comparison. Local replay of those bytes through the staging revision's handler with simulated Telegram transport returned the fallback at image-format validation. A JPEG conversion and a JPEG crop of the same attachment both returned level 16 and 20% speed with real local Tesseract. The original inbound Telegram bytes and encoding remain unknown. Provided the tested JPEG directly to the owner.

**Staging smoke test complete.** On 8 December 2026 (Brisbane), the owner confirmed the tested JPEG worked in the paired private Telegram chat on Coolify staging revision `0f09e9f157a57dc03632a10ca3aeefd5215c4680`. The positive sample was an internet-sourced boots tooltip requiring level 16 with 20% increased movement speed. Together with the earlier HTTPS health check and owner-confirmed text reply, this completes the requested staging checks. Market pulls and scheduled sends remain disabled.

## PoE 1 character pilot · 8 December 2026 (Brisbane)

Tested implementation revision `59cad9d` locally on macOS with PHP 8.5 and disposable SQLite. The full suite passed 85 tests / 583 assertions, TypeScript and Vite passed. The local conversation test covered two guide choices, selecting before naming, Act 4 progress, early maps, item inspection, saving versus equipping, a show-only filter block, switching characters and returning a manual guide review. The public one-shot league capture returned four real league IDs at 10:42 UTC. See [API evidence](docs/research/API_CAPABILITIES.md#poe-1-play-test-capture--8-december-2026) and the [owner play-test script](docs/product/telegram-companion.md#first-poe-1-character-play-test).

This revision uses the provider’s Covens league ID and migrates the prior PoE 1 display-name key. An authorised real character-level capture, the new conversation on the staging phone and in-game filter import remain pending. No production, scheduler or webhook configuration was changed.

On 8 December 2026, Coolify finished rolling out `fd93e01682addf7281646e7896d90fe1032475b0` from `telegram-pre-vendor` to **PoE Telegram Staging Web**. The rolling update completed at 10:48:24 UTC. Coolify logged execution of the post-deployment command. The public staging `/up` returned HTTPS 200. The staging resource had no Coolify scheduled tasks. In the private staging chat, the owner confirmed the opening shortlist, the RF Chieftain suggestion after requesting fewer buttons, and recall of Act 4, level 38 and the levelling skill on a subsequent message. The gear-target conversation and in-game filter import still await owner confirmation.

On 8 December 2026, the linked Telegram Web owner session exercised the build conversation on staging revision `fd93e01` after reconfirming the resource had no Coolify scheduled tasks. The bot offered both starters, refined to RF, showed the pathway, and saved a separate WebPilotRF profile. A subsequent “What’s next?” echoed Act 4, level 38 and the explicitly reported levelling skill. Its show-only Ruby Ring cue appeared in Telegram. The pasted synthetic ring returned +24% fire resistance and +15 maximum life. Keeping it for later preserved the target. Reporting it equipped advanced advice to regeneration and Fire Trap links and prompted removal of the ring block. “Starting maps” produced early-map advice. The active profile was restored to EmberTest and its earlier Act 4, level 38 and outstanding ring target were confirmed. Native in-game filter behaviour and an authorised real GGG character read remain untested.

The natural-language PoE 1 pilot includes a pinned local Model2Vec encoder and stores the last suggested build in the current shortlist. Candidate guidance comes from the existing checked guide catalogue. No hosted model, extra service, or AI credential is required.

**Live conversation verification, 8 December 2026.** Coolify completed the staging rollout of `6ec29141b31fdaec8358ca09f13b6b5c7703f268` at 11:27:57 UTC. The staging resource had no Coolify scheduled tasks. In the paired Telegram Web session, “Starting fresh in PoE 1, what should I roll?” opened the shortlist. A preference for wandering through packs with little clicking selected RF as the recommendation. A boss follow-up about “that one” returned RF-specific advice, and a question about junk gear compared both guides. “Okay, let’s try that one” chose RF. The separate AshDialogue profile remembered Act 3, level 29 and Sunder in response to “What are we aiming for next?”. Restored EmberTest as the active profile. This release passed 86 PHP tests / 595 assertions on disposable SQLite, TypeScript and Vite.

On 8 December 2026 Coolify staging deployed `8d869d8` on telegram-pre-vendor. The staging resource had no scheduled tasks. In Telegram Web the original two starters appeared first. “Neither sounds fun and I’d rather play minions” prompted a PoE Vault lookup offer. “Yes please” returned BalorMage’s patch 3.30 Poison SRS guide with its URL, check date, temporary minion play style and gear transition. A second “Yes” opened the Witch campaign-to-maps pathway. Restored EmberTest as active. The local disposable SQLite suite passed 87 tests / 604 assertions, and TypeScript and Vite passed.

On 8 December 2026, verified release `83367c57d26168621d68057aa950706d942d493b` on Coolify Telegram staging. The staging resource had no Coolify scheduled tasks. In Telegram Web, “I feel like playing cheap bow totems in PoE 1” offered a lookup. “Yes please” found POEGuy’s Explosive Arrow Ballista Hierophant in PoE Vault’s live index, linked its 3.30 guide, explained the totem play style, and reported the publisher’s Low Budget and League Starter tags. The bot saved the discovered build for BowIndexPilot and recorded Act 2, level 19. Restored EmberTest. Disposable SQLite passed 88 PHP tests / 613 assertions. TypeScript and Vite passed.

## Private companion vertical slice · 8 December 2026 (Brisbane)

Tested on the isolated Coolify Telegram staging resource with the owner's permission after confirming no Coolify scheduled tasks. Production, production webhooks, scheduled sends and staging market pulls were left alone. The staging web resource uses the optional Dockerfile target `pob-staging`.

- On `0cf212f`, private Telegram replies returned real headless PoB results for six synthetic scenarios across the two games. The test ring changed life from 60 to 110 in PoE 1 and 65 to 118 in PoE 2. Lowering Fireball from level 20 to 19 reduced DPS from 1608.6 to 1339.3 and 124.8 to 110.3 respectively. A separate private synthetic import returned a reachable one-point PoE 1 route with 1769.5 DPS after checking twelve routes.
- On `6cbfa33`, a discovered bow guide returned Holy Flame Totem, Combustion and Infused Channelling at Act 2 level 19. After reporting Act 4 level 38, Library progress and switching to Explosive Arrow, the filter review included a four-link bow and a different character's Ruby Ring. Accepting and requesting the file delivered a 163-byte native PoE 1 prefix. The independent Toxic Rain guide returned its author's level 12–33 skill and item examples. Staging also returned a separate PoE 2 exact-base preview and declined to price an owner-reported holding without a matching observation.
- Live testing found two reproducible guide regressions, Unicode act ranges and a PHP interpolation error on skill transitions. Both were repaired and replayed. Separately replayed a sanitized regression against an earlier checkout, confirmed the test failed, applied the fix and observed a pass. The private bug intake produces a fixture handoff for developer review.
- On `4594985f83f348c71a4c6702b7e7ba8ca116be82`, local disposable SQLite passed 93 tests / 645 assertions, TypeScript and the Vite production build passed. This revision connects saved play-session decisions, per-candidate skip, PoB goal follow-ups, baseline validation and evidence-based PoE 2 filter previews.
- The staging bow profile retains the reported Act 4 progression used in testing. The original named PoE 1 character is selected again. Native desktop swap parity and in-game import are outstanding. PoE 2 1.0 requires refreshed guides, engine data and filter validation. Private endpoints require approved OAuth; see the [integration record](docs/research/API_CAPABILITIES.md).

Coolify completed the rolling update of `4594985` at 12:56:25 UTC. HTTPS `/up` returned 200. In the paired Telegram Web chat, “I have ten minutes, what matters next?” returned the original RF character's reported Act 4 level 38, sustain and Ruby Ring checks, the guide link and an unchanged filter review. The final release also repeated the PoE 2 synthetic one-point projectile damage comparison, 124.8 → 137.3 skill DPS, with the engine and desktop-verification caveats.
