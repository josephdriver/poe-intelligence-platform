# Development checkpoint
## Completed work and current milestone
Milestone 1 now runs end to end against current GGG and poe.ninja data. Current work is personalisation and prospective evaluation. Milestones 2–6 have working slices. See ROADMAP.md for detailed acceptance gaps.

## Working functionality
- Demo league with 772 hourly observations, a reproducible discount strategy, a synthetic community source processed into a corroborated candidate, historical charts and risk-aware manual positions.
- Observed markets browser at /observatory with real source links, denomination, timestamps, pagination, snapshot history, market candidates, recent releases and paper performance grouped by source and version.
- League-specific capital, entry limits, aggregate commitment, progression level in demo settings, queue and dismissal, reservation checks, closed positions and realised/unrealised demo P&L.
- Manual inventory lots, dated acquisition costs, partial sales and wallet credits. Optional Telegram send transport, owner callbacks, duplicate/cooldown suppression, daily summaries and UTC quiet hours. Local previews and deterministic extraction need no credentials.
- Incremental paper evaluation by source preserves the detection horizon. Incomplete hourly paths are unscored. Intra-hour decisions use the next fully observed post-decision hourly reference.

## Verified integrations and test results
Real historical import returned 446 quotes, 297 expired venue-gap candidates, zero duplicate quotes on replay. Real GitHub discovery returned 10 releases. The synthetic replay is a separate data source. PHPUnit passed 17 tests with 87 assertions. Two Chromium tests passed, including the full mobile manual trade journey. TypeScript and Vite passed. A private production Compose smoke test verified unauthenticated 401, authenticated page access, PostgreSQL seeding and pg_dump/pg_restore into an isolated database. CI is configured; hosted execution is unverified.

## External blockers and known limitations
Both market hosts are reachable and GitHub write access is verified. Telegram credentials and a local model are absent. Real sends and model inference have not been exercised. The historical Scout snapshot alone cannot establish post-detection performance. New GGG streams start at the last finished hour. No public deployment was performed.

## Resume development
From a clean checkout follow README.md for runtime dependencies and the local .env. In the current Cloud checkout:
```sh
cd /workspace/poe-intelligence-platform
docker exec -w /app poe-terminal-dev php artisan migrate --seed --force
docker exec -w /app poe-terminal-dev php artisan market:archive
docker exec -w /app poe-terminal-dev php artisan community:discover
docker exec -w /app poe-terminal-dev php artisan paper:evaluate
docker exec -w /app poe-terminal-dev php artisan test
npm ci && npx tsc --noEmit && npm run build
CHROMIUM_PATH=/usr/bin/chromium npx playwright test tests/browser/terminal.spec.ts
```
The local demo listens at http://127.0.0.1:8781. For a fresh disposable demo database, run the full browser suite with DISPOSABLE_DEMO=1 and TEST_URL pointing to that server. It records a purchase and sale.

## Next implementation tasks
1. Validate the current adapters from a permitted host. Record a sequence of hourly digests, confirm cursor semantics and freshness, then enable opt-in scheduling.
2. Test a real creator discovery against current market aliases. Validate optional local inference and capture false-positive examples.
3. Reconcile mark-to-market totals across manual stash lots and opportunity-linked positions. Expand regression coverage for concurrent fills on PostgreSQL.
4. Collect sufficient outcome observations for strategy calibration. Finish verified crafting inputs, capital-aware investment signals and progression recommendations.

YouTube channel watchlists have a metadata-only adapter with mocked HTTP coverage. Live YouTube credentials, live Telegram delivery and real model outputs remain unverified. The final mobile browser run used a separate SQLite database and verified two ledger rows there. The main demo was checked for its original 60 Ex and empty trade ledger after an earlier browser run wrote two test fills to it.

The GGG scheduler checks eligibility every five minutes. Each advancing historical page permits another request after five minutes. At the current boundary or after failure, the hourly cooldown applies. A longer upstream Retry-After on HTTP 429 takes precedence. Contract tests verified catch-up and idle behaviour. The private demo was restarted after the Cloud runtime resumed.

## Current-provider verification · 2026-12-02
The Laravel poe.ninja collector stored 51 currency snapshots for Forbidden Rites in divine denomination. The observed explorer served this market. GGG returned HTTP 200 and advanced its initial cursor by 3,600 seconds; both early historical pages were empty. Nonempty GGG normalization and repeated current-market observations remain to be verified.

## Official hourly validation
Imported 24,523 GGG quotes across two bounded windows. Retrospective detection produced 482 candidates in the July window and nine in the December window. The July sample had 67 target touches across 427 one-hour observations and 84 across 143 six-hour observations. Coverage and sample selection differ by horizon. These are markouts, not fills.
The private Cloud scheduler container poe-market-scheduler runs schedule:work against the shared workspace database, collecting Forbidden Rites prices using Exalted Orb as reference. No wallet balance or live game action has been assumed. To resume this environment run docker start poe-terminal-dev poe-market-scheduler, then open /observatory. See README for bounded replay and name import commands.

## Execution and operations checkpoint
The observed feed and optional Telegram alerts link to /opportunities/{id}. Owners can dismiss leads before configuring a wallet. Queued and open holdings suppress repeated entries. The stash flags high-price, high-volume conditions in existing holdings. Farming uses the owner’s measured runs. Both scheduler and worker reported recent heartbeats in /operations. Whole-unit conversion scenarios now use historical GGG pair quantities. Optional budgeted model extraction passed simulated HTTP and failure tests. No paid call was made. SQLite and PostgreSQL suites each passed 24 tests and 125 assertions. The hosted browser journey passed on 0a45195.

The live terminal now has market watchlists, feed filters, relative-currency comparisons, hourly-return correlations, permanent candidate details and per-publication evidence tracking. SQLite and PostgreSQL each passed 29 tests (148 assertions); a separate PostgreSQL process-contention check passed. Both Chromium browser journeys passed in an isolated database. Five observed pages were checked at 390 and 1440 pixels without horizontal overflow. Screenshots are under docs/screenshots.
