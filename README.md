# Wraeclast Exchange Observatory
Private PoE 2 economy research terminal for reviewing opportunities, reserving capital and recording manual trades. The local demo starts with 60 Ex and fixed synthetic prices. Observed markets appear after a provider import. Telegram delivery is optional. See [release status](PROGRESS.md) for the environments verified.

## Local demonstration
Use PHP 8.4.1+ with SQLite, Composer and Node 24.
```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm run build
php artisan serve --host=127.0.0.1 --port=8781
```
Open http://127.0.0.1:8781. Review an opportunity, queue it, confirm a manual one-unit purchase and record its sale from Portfolio. The Performance view tracks observed synthetic price changes independently of these decisions.

Open [Build Watch](http://127.0.0.1:8781/build-watch) to inspect guide roles, discover uploads and import permitted transcripts. Set MARKET_LEAGUE to the league in the observed quotes. Set YOUTUBE_CHANNELS to the creator channel ID and run `php artisan community:youtube` to fetch the public feed. The Laravel scheduler repeats collection every six hours. Local verification used Zizaran (`UCAG3CiKOUkQysyKCXSFEBPA`). [Integration configuration](docs/deployment/coolify.md)

## Verification
```sh
php artisan test
npx tsc --noEmit
npm run build
npx playwright install chromium
DISPOSABLE_DEMO=1 TEST_URL=http://127.0.0.1:18784 npx playwright test --workers=1
```
Before running Playwright, start and verify a separate disposable seeded server as described in [PROGRESS.md](PROGRESS.md). TEST_URL and CHROMIUM_PATH override the URL and browser executable.

## Private Compose installation
Set OWNER_PASSWORD_HASH, APP_KEY and POSTGRES_PASSWORD in the local environment, then run docker compose up --build -d and docker compose exec app php artisan migrate --seed --force. The app listens on localhost port 8780. Use access control before enabling any external ingress. PostgreSQL holds durable state, with Redis for cache and queues.

## Sources
See docs/research/API_CAPABILITIES.md for the source register. Live capture is experimental and opt-in. The demo uses fixture history. The observed explorer reads imported provider records. No game credentials are required.

## Observed data
After local setup, run:
```sh
php artisan market:archive
php artisan community:discover
php artisan paper:evaluate
```
Open http://127.0.0.1:8781/observatory to inspect the archived market and actual creator releases. Use /demo for the synthetic replay. Current collectors require permitted access to web.poecdn.com or poe.ninja. Configure the desired league in .env and run php artisan schedule:work to enable scheduled jobs.

[Capability evidence](docs/research/API_CAPABILITIES.md) · [Architecture](docs/architecture/market-pipeline.md) · [Strategies](docs/strategies/evaluation.md) · [Private Coolify setup](docs/deployment/coolify.md) · [Recovery](docs/deployment/recovery.md) · [Screenshots](docs/screenshots)

Personal stash at /stash records existing holdings, unknown or known unit cost, acquisition date and partial sales. Each confirmed sale credits its own market wallet. An archive mark is valued at the archived observation date. Manual lots have their own P&L view.

## Live and historical exchange research
Set MARKET_LEAGUE, MARKET_REFERENCE, MARKET_CONTACT and MARKET_ENABLED. New live streams begin with the most recently completed UTC hour. Existing cursors resume from their stored position. Run:
```sh
php artisan migrate --force
php artisan market:names
php artisan market:ingest
php artisan schedule:work
```
The home route opens observed markets once provider data exists. The synthetic terminal remains at /demo. For a bounded historical backtest, run these commands separately from the scheduler:
```sh
php artisan market:replay 1783044000 32 "Runes of Aldur" Metadata/Items/Currency/CurrencyAddModToRare
php artisan paper:evaluate
```
The replay reads up to 48 completed hourly digests per call. Completed file-cache pages can be reused for seven days. Repeating an import preserves stored quotes and decisions.

Use /opportunities/{id} for one observed candidate’s evidence, calculation, execution checklist, manual fills and paper results. Use /farming to record play sessions and configure accessible content. /operations shows scheduler and queue-worker heartbeats, provider health and the optional model budget. Run `php artisan queue:work --sleep=5 --tries=2` alongside the scheduler in local installations.

Search /markets by commodity name and save individual series to a personal watchlist. In the price-history chart, choose another commodity to view the historical same-hour exchange ratio, its 24-hour change and paired hourly-return correlation. Use /intelligence for source excerpts and per-creator paper outcomes.

Use /queue to manage all observed reservations and positions. Historical seven-day results, sample counts and their limitations are in [the strategy evaluation notes](docs/strategies/evaluation.md).

In observed Capital settings, choose a maximum percentage of cash per entry, minimum reported traded units, ranking priority and whether community evidence is required. Scheduled Telegram alerts additionally require a candidate detected during collection. Historical replay leads remain available for manual review.

Use **Daily research** (/daily) for a short-session bulk-flip and unique-equipment shortlist. Compare activity across two half-days, enter both sides of a manual bulk trade, and review unique pricing and listing counts within a separate gear budget. Run `php artisan market:uniques` with MARKET_LEAGUE and MARKET_CONTACT set to start collecting gear valuations. NINJA_ENABLED schedules one of the eight unique categories every two minutes. Each category is checked every 16 minutes, and currency is checked every ten minutes. Identical responses add no price snapshots. [Daily screen](docs/screenshots/daily-research.png)

**Planning a drop.** Search Markets for the item and choose “I found this · compare options”, or open an existing holding in Stash. Reserve what your build needs. The planner compares the remaining quantity against a direct sale, same-hour two-leg currency exits and supported three-for-one reforges if you confirm the bench unlock. Enter confirmed proceeds and an upgrade reserve to look for affordable next steps in that currency. Planning alone never changes holdings or cash.

**Build watch and session briefs.** Open /build-watch to review guide dependencies for the configured league and choose play nights, local time zone, notification hour and spending ceiling. Enter an attributed guide reference manually or import a local JSON array with `php artisan guides:import file.json`. Each object has quote_id (the exact current-league quote), url, creator, build, published_at (UTC), role (required, optional or upgrade) and evidence. Use `php artisan alerts:session --preview` to inspect the brief without delivery. With Telegram configured and TELEGRAM_SCHEDULED enabled, the scheduler checks every fifteen minutes. Session preferences replace routine hourly and daily alerts for that league. The digest is capped at four leads; empty sessions are silent. Removing the schedule restores the existing notification settings.

GUIDE_FEEDS accepts comma-separated HTTPS RSS/Atom URLs from Maxroll, Icy Veins or Mobalytics for which publisher access has been confirmed. No publisher URL is enabled by default. GUIDE_BUILD_NAMES accepts comma-separated build names to track. `php artisan guides:discover` processes feed metadata. Automatic dependency attribution requires an author, explicit current league, an unambiguous watched build in the title and a matching affirmative item requirement in the summary. Other published entries are retained for review. Guide links can also be discovered in watched creator metadata; such links alone confer no item or popularity evidence. `php artisan guides:evaluate` records qualifying observations and evaluates later price movement. Fill and return on investment remain unknown.

**Telegram workflow.** In the owner's private bot chat use `/brief`, `/queue`, `/check ID`, `/queue_item ID`, `/dismiss ID` or `/release ID`. Use `/stash` to find a recorded lot. `/listing LOT QUANTITY PRICE_PER_UNIT` prepares a manual listing draft in that lot's denomination. The owner enters the listing in game. After a completed stash sale, `/stash_sold LOT QUANTITY TOTAL_NET_PROCEEDS` records the actual cash received. For one-unit opportunity-linked positions use `/bought ID ACTUAL_COST` and `/sold ID NET_PROCEEDS`. Each command updates only the research platform. Configure Telegram's webhook to receive both message and callback_query updates. Set APP_URL to your own reachable authenticated dashboard origin to use its links from a phone.

Open **Personal stash → Evaluate the practice character and stash** at `/practice` for a synthetic early-map Ranger playing a few evenings a week. The page applies the latest stored GGG Exalted Orb observations for `MARKET_LEAGUE` to six example holdings. Missing prices stay unknown. Run `php artisan practice:evaluate` for JSON. Practice reads observations without writing holdings, trades or alerts.

### Codex review of live opportunities

Run `php artisan research:inbox` on the application instance to read pending observed signals, prior-day median prices and attributed excerpts. A scheduled Codex task can read this JSON and submit one review on stdin to `php artisan research:review`. The fields are `ticket`, `role`, `content_id` and `check`. Use the ticket from the inbox. Supported roles are required, optional, replaced, advised against and unclear. Use unclear and null content_id when there is no linked evidence. Supported checks are bid, spread, baseline and guide. Guide checks require a supplied source. The app revalidates current tickets, stores reviews idempotently and displays them on the opportunity. Eligible individual Telegram alerts include the research check through the existing notification path.
