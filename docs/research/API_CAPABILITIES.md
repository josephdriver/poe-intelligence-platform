# Capability register
Documentation inspected 2026-12-02. Local HTTPS requests to GGG, poe.ninja, Craft of Exile and Google developer documentation failed before an HTTP response. A documentation lookup independently returned the GGG and poe.ninja references. Production payload verification is outstanding.

|Source and documentation|Capability and access|Freshness, history, limits and use|Decision|
|---|---|---|---|
|[GGG exchange](https://www.pathofexile.com/developer/docs/reference#currencyexchange)|Documented public PoE2 hourly pair aggregates including two traded quantities. Current hour excluded.|Cursor pagination, wait at hourly boundary. Older history may be removed. No fill or live depth guarantee.|Historical volume-weighted ratios only. Confirm payload and terms before scheduling.|
|[GGG accounts](https://www.pathofexile.com/developer/docs/reference)|Account characters documented. Account stash endpoint labelled PoE1 only. OAuth application registration for account access.|Scopes require verification for each realm. No approved client configured.|Manual inventory.|
|[Trade](https://www.pathofexile.com/trade2)|Manual website. No sanctioned third-party order placement verified.|Listing counts differ from executed volume. Availability of asynchronous purchases depends on current mechanics.|Manual price and availability checks.|
|[poe.ninja](https://poe.ninja/docs/api)|Supported public PoE2 economy league, exchange and stash item overviews. Internal builds endpoints prohibited.|Roughly hourly exchange updates, HTTP cache around five minutes. Descriptive contact user agent and conditional caching requested. No SLA.|Potential secondary provider. No runtime response obtained.|
|[Craft of Exile](https://www.craftofexile.com/)|Simulator. Reuse rights, weights and PoE2 coverage unverified.|No API contract, history or redistribution licence confirmed.|Do not import weights.|
|[Path of Building PoE2](https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2)|GitHub repository metadata returned HTTP 200. Build planner and possible modifier reference.|Version and asset-specific licensing require review. No price history verified.|Research only.|
|[YouTube](https://developers.google.com/youtube/v3)|Official metadata API, API key or OAuth. Caption downloads require authorisation.|Quota applies per method. Velocity requires repeated observations. Transcript access unverified.|Metadata only after credential setup.|
|[Reddit](https://www.reddit.com/dev/api/)|API onboarding and approved use need verification.|Limits, retention and reuse rights unverified.|Disabled.|
|[Official news](https://www.pathofexile.com/forum/view-forum/news)|Manual announcement links. Feed permission unverified.|Publication-driven. No freshness guarantee.|Human-reviewed catalysts.|

A second, browser-based read of [poe.ninja league discovery](https://poe.ninja/poe2/api/economy/leagues) returned JSON objects containing id and name. This verifies league discovery via the research client only. It could not fetch the Standard exchange overview or GGG digest. The GGG adapter has contract-fixture coverage and remains disabled by default.

[YouTube caption download](https://developers.google.com/youtube/v3/docs/captions/download) requires permission to edit the video and OAuth. The documented method costs 200 quota units. Public visibility alone does not grant transcript access.
