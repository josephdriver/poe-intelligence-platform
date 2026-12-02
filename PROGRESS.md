# Development checkpoint
## Working today
Run the credential-free demo using README.md. In this workspace the project is mounted into poe-terminal-dev on loopback port 8781. The fixed simulation clock is 2026-01-09 00:00 UTC. The database contains 772 fixture observations over four commodities. Thresholds, source and denomination are explicit. Select a ranked opportunity to inspect its trailing price series and manual entry and exit checks. Reserve a unit, record the actual demo purchase amount and later close from Portfolio. Reseeding preserves decisions. Settings constrain reservation and total committed capital.

The performance table measures market movement and target touches at five horizons. It leaves unobserved horizons empty. Entry fills are unverified. Synthetic recovery patterns demonstrate the workflow and cannot establish strategy effectiveness. The local Alerts view previews a notification; the Intelligence view relates an explicitly fictional build note to market candidates.

## Decisions and verification
- Laravel 13 modular monolith, Inertia React, TypeScript and Tailwind. SQLite locally and PostgreSQL with Redis in private Compose. The loopback development server uses an available PHP 8.5 image. The deployment image uses PHP 8.4.
- One-unit positions simplify capital accounting. Row locks serialize balance and reservation changes on PostgreSQL.
- The GGG adapter has contract-fixture coverage. A digest prices one asset in the configured reference using actual aggregate traded quantities. Each observation is timestamped at the end of the hour. Live capture is opt-in and isolated from the replay.
- PHP tests cover contracts, duplicate ingestion, replay, paper horizons, queue transitions, cash limits, double-fill rejection, craft EV and route capacity. TypeScript, Vite and Chromium queue tests pass. PostgreSQL migrations, seeding and browser queue actions were smoke-tested with Compose. The managed build required mounting the environment CA during dependency downloads.
- No game accounts, external notifications or paid model calls are used.

## Continue in this order
1. Validate a real GGG digest and cursor succession on a permitted connection. Verify the game's reference IDs and contact identifier. Add durable per-provider checkpoint and error history, bounded historical catch-up, freshness alarms and a separate live league selection. Current capture processes at most one historical page per hour and uses the cache for its cursor. The UI intentionally reads the demo league.
2. Extract the paper evaluator from replay into an incremental scheduled job. Store immutable configuration snapshots per version, real observation availability timestamps, entry evidence, missing-data reasons, and cost-adjusted paper scenarios. Add integration tests for late and corrected observations.
3. Extend the directed graph and outcome distribution calculators with source-linked validated inputs. Research Models currently uses hypothetical rates and probabilities. Implement entry and exit validation, commodity investment signals, inventory imports and progression-aware farming only when mechanics and inputs are verified.
4. Add watchlists, creator metadata ingestion, velocity history and independent corroboration. Extend the preview with opted-in Telegram delivery, authenticated callbacks, quiet hours and durable delivery deduplication. Add cost-capped AI extraction with schema validation and cited evidence.
5. Add private authentication, operational monitoring, backup/restore testing and a live-market staging soak before production. The single-owner demo must stay on loopback or behind authenticated private ingress.
