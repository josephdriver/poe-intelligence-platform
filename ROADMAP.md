# Milestone status
|Milestone|Working vertical slice|Open validation|
|---|---|---|
|0 · Local foundation|Labelled synthetic replay and a separately seeded manual trading journey.|Repeat the local release checks on fresh checkouts.|
|1 · Markets|Current GGG and poe.ninja ingestion, historical archive, scheduled collection, deduplication, charts, filters, relative values, watchlists and price-dislocation detection.|Monitor collection through source schema changes and league transitions.|
|2 · Community|GitHub releases and planner changes, optional YouTube uploads, structured extraction, contemporaneous price checks, multiple-source attribution.|Real YouTube and model validation require configured services. Measure future source effectiveness.|
|3 · Execution|Per-market wallets, ranking, reservations, manual fills, stash sales and sale reviews, dedicated queue, Telegram callbacks and daily digests.|Real delivery, live affordability and actual results require owner configuration. Extend ranking preferences from observed owner behaviour.|
|4 · Evaluation|Scheduled expiry, consecutive-path evaluation, distinct prospective and retrospective decisions, entry checks, source metrics and historical replay.|Collect prospective horizons and evaluate another league before calibrating strategies.|
|5 · Advanced strategies|Same-hour conversion cycles with capacity and slippage, Liquid Emotion comparisons, manual farming journal and weighted personal returns.|Prospective investment thesis validation and measured farming throughput.|
|6 · Production readiness|PostgreSQL and SQLite suites, race test, mobile E2E, owner auth, health checks, private Compose deployment instructions and recovery drill.|Owner-approved hosting, off-host backups and long-running workload monitoring.|

## Release checkpoints

| Checkpoint | Status | Acceptance test and evidence |
|---|---|---|
| 1 · Local MVP | Passed, 6 Dec 2026 | At `8793835`, 47 PHP tests, TypeScript, Vite and two Chromium journeys passed. Fresh observed pages rendered empty. Only the disposable database recorded the two fills. |
| 2 · Isolated Coolify project | In progress | Verify the separate project, source revision, private database and cache, persistent volume, owner challenge and valid TLS. Initial five-service deployment of `8793835` completed. HTTPS health and anonymous rejection passed. See PROGRESS for the last deployment result. |
| 3 · Running service | Pending production verification | Check owner login, /up, migrations, both heartbeats, a current-league quote, persistence across web restart and isolated recovery. Verify the review writer and alert ownership before enabling delivery. |
| 4 · Entry followed by exit | Implemented in `1cd83f6`; production verification pending | At 24 and 72 hours compare an affordable observed entry and subsequent exit with holding currency. Test gaps, expiry, out-of-order data and look-ahead. Show provenance, decision time, strategy version and unknown execution costs on the opportunity. |
