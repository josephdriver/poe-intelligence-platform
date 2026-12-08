# Private Coolify deployment
Use a Docker Compose resource pointing at compose.yaml. Keep PostgreSQL and Redis internal. The default app port binds to loopback. For remote access configure an authenticated HTTPS ingress with the app service’s internal port 80. Keep APP_DEBUG false. Set APP_URL to the private HTTPS origin. Scheduler and worker must share the app's configuration.

Supply APP_KEY, POSTGRES_PASSWORD and OWNER_PASSWORD_HASH through Coolify secrets. Generate an application key with php artisan key:generate --show. Generate a password hash locally using a trusted password manager or PHP password_hash with PASSWORD_DEFAULT. Preserve dollar signs when entering the hash. The HTTP Basic username is owner. Without the hash, production web access returns 401. Check that /up responds, the UI challenges anonymous access and the authenticated owner can see the terminal. Use TLS for credentials.

Set the post-deployment command to `php artisan migrate --force` in the `app` service. On the first production start this creates a clean observed schema. Run php artisan db:seed --force for the labeled demo, then php artisan market:archive for the separate observed dataset. Check php artisan schedule:list, the worker logs and the Observed markets ingestion history. No automatic external deployment is configured.

## Provider settings
MARKET_ENABLED enables GGG polling. Historical catch-up is limited to one page every five minutes, with the next boundary check scheduled for five minutes past the next UTC hour. Set MARKET_LEAGUE, MARKET_REFERENCE (upstream currency identifier) and MARKET_CONTACT. NINJA_ENABLED optionally enables ten-minute conditional currency checks and rotating unique checks every sixteen minutes per category. New streams start at the latest completed UTC hour. Existing streams resume their stored cursor. Use market:replay for bounded historical windows. Run community:discover for watched GitHub repositories configured by COMMUNITY_CREATORS. Replace the list with a comma-separated set of owner/repository names.

Use alerts:send --demo for local notification previews with no token. Actual delivery requires TELEGRAM_BOT_TOKEN and TELEGRAM_OWNER_CHAT. Set TELEGRAM_SCHEDULED to enable hourly eligible observed alerts. TELEGRAM_QUIET_START_UTC and TELEGRAM_QUIET_END_UTC specify hours from 0 to 23. Set TELEGRAM_WEBHOOK_SECRET and register the HTTPS /api/telegram/callback URL with Telegram setWebhook using its secret_token parameter. The callback accepts private-chat actions from the configured owner. Only the callback route needs inbound Telegram access.

LOCAL_EXTRACTION_MODEL enables the OpenAI-compatible service on the PHP runtime's own loopback port 11434. No model is downloaded automatically. Default extraction works entirely offline.

TELEGRAM_DAILY_DIGEST enables one eligible-opportunity summary per UTC date when the owner is outside quiet hours. Set MARKET_ITEM_ALIASES to a JSON object mapping source item IDs to names used in creator content.

Comma-separated YOUTUBE_CHANNELS enable six-hour public upload discovery. With YOUTUBE_API_KEY set, the adapter reads up to ten uploads through the Data API. Without a key it reads the public channel Atom feed.

Open /operations to verify scheduler and worker heartbeats (stale after three minutes), provider status, failed-job count and UTC AI usage. Start both the scheduler and queue worker in the same cache namespace as the app.

External OpenAI-compatible extraction is opt-in. Configure AI_REMOTE_ENABLED, AI_CHAT_ENDPOINT (HTTPS), AI_MODEL, AI_API_KEY, AI_INPUT_USD_PER_MILLION, AI_OUTPUT_USD_PER_MILLION and AI_DAILY_BUDGET_USD. Use the provider’s current rates, including any model-specific surcharges. The application reserves estimated spend before sending, caps the requested completion at 500 tokens, records reported usage and retains the reservation after ambiguous failures. Actual provider billing depends on its rates. Zero budget disables remote calls. No remote service was called in verification.

## Source evidence and play-night alerts

Configure approved publisher RSS or Atom URLs in GUIDE_FEEDS and named builds in GUIDE_BUILD_NAMES. Run `php artisan guides:discover` and inspect Build Watch. Each reference carries its published or revised time, author, item, role and excerpt. The parser recognizes explicit sentences such as “This build requires Gold Ring”, “Gold Ring is now optional”, “Gold Ring has been replaced” and “I advise against Gold Ring”. The dashboard also accepts an owner-attributed reference.

Set YOUTUBE_CHANNELS to the selected UC channel IDs. Run `php artisan community:youtube` or wait for the six-hour poll. In Build Watch expand the upload, paste its authorized transcript and select the permission. The source evidence list links passages back to their video. The transcript permission checkbox separately allows remote processing.

Enable AI_REMOTE_ENABLED with the HTTPS endpoint, API key, model, both per-million-token prices and a positive AI_DAILY_BUDGET_USD. AI_PERMITTED_SOURCES is a comma-separated list of source identities cleared for remote processing, such as `guide-feed:maxroll.gg` or `youtube:UC…`. Imported transcripts carry their own permission. The hourly `research:passages` job checks guide and video evidence. Repeated prompts reuse their recorded result. Operations shows the UTC daily allocation.

Inspect `php artisan alerts:guide-changes --preview` and `php artisan alerts:session --preview` before enabling scheduled Telegram delivery. Confirm which scheduler owns the bot. With TELEGRAM_SCHEDULED enabled, pending guide changes are checked every minute. Play-night guide entries have independent delivery receipts. A row left in sending or unknown after an interrupted send requires checking the owner's chat before retrying.

## Three-hour Codex review job

The job needs a dedicated high-entropy bearer token. Store its lowercase SHA-256 digest in RESEARCH_REVIEW_TOKEN_SHA256 and the token itself in the job's secret store. Use HTTPS. The token permits only the two research routes. Keep the dashboard owner password separate.

For each run, fetch `GET /api/research/inbox` with the bearer token. The JSON object maps current tickets to evidence packets. If empty, finish without writing. For each applicable ticket, inspect its exact item and citations, then send the same bearer token and a JSON object to `POST /api/research/reviews` containing ticket, role, check and optional integer content_id. Choose bid, spread, baseline or guide for the check. Choose required, optional, replaced, advised against or unclear for the role. Use unclear when no citation supports a role and omit content_id when there is no source. A 204 acknowledges a stored or repeated review. A 422 requires re-reading the inbox. The job has no Telegram delivery role. Verify cutover of the previous job before scheduling the production target.

## Private test: one item photo
On an isolated branch deployment, first verify `/up` and owner-only text replies using a dedicated private bot, a separate database/cache and `TELEGRAM_SCHEDULED=false`, `TELEGRAM_DAILY_DIGEST=false`, and `MARKET_ENABLED=false`. Keep the live bot's webhook unchanged. Configure the test bot credentials in Coolify secrets, not in the repository or chat. Confirm ownership and approval before live messages.

Once the text test passes, set `TELEGRAM_VENDOR_PHOTOS_ENABLED=true` in the test app. Send a single cropped English tooltip as a Telegram photo (not an album or an attached document), with no caption or “Should I vendor this?”. Verify a clear low-level movement-speed boot yields a possible keeper and that an unclear or unmatched photo does not clear it for sale or salvage. The trial supports only a visible base ending in “Boots” and legible level requirement and movement-speed lines. For unsupported bases, use the copied item text.

The default-off photo check downloads a bounded copy from Telegram into memory and runs bundled English Tesseract locally. It stores only the existing update receipt, not images or transcripts, and does not contact any AI provider. An album or an explicitly captioned bug report does not enter the OCR path. There is no stash scan or market valuation in this test.
