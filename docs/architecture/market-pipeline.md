# Data flow and trust boundaries
Market sources write quotes keyed by source, league, item, denomination and observation time. GGG aggregates use the end of the reported hour. Archive records use the embedded snapshot epoch. Current overview responses use retrieval time. Keep analyses within a single denomination and source. An unchanged HTTP response supplies no new observation.

GGG cursor commits, normalized rows and strategy evaluation share a transaction. A failed call records a provider run and leaves the cursor available for retry after cooldown. An immutable archive is verified against its SHA-256 before parsing. Its two reference-converted venue prices permit retrospective valuation comparisons within the same snapshot.

Creator discovery polls allowlisted GitHub release repositories. Optional local model extraction has no tools and only accepts a listed item plus a verbatim excerpt containing that item. Signals require a recent source and a qualifying same-league quote. Configuration accepts no remote paid-model URL. Without the local model, deterministic matching uses the same evidence rule.

Account locks serialize cash, reservations and fills per league, source and denomination. Telegram callbacks share the same position book, check both sender and chat and consume a durable callback receipt. Production UI routes require an owner password. Telegram credentials belong in the environment.

Manual stash lots record prior holdings separately from one-unit opportunities. Partial sales atomically reduce the remaining quantity and credit the corresponding wallet. Duplicate sale receipts are ignored. Unknown acquisition cost yields unknown profit. Keep the stash P&L view separate when reconciling hand-entered stock against opportunity-linked positions.
