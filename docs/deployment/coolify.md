# Private Coolify deployment
Use a Docker Compose resource pointing at compose.yaml. Keep PostgreSQL and Redis internal. The default app port binds to loopback. For remote access configure an authenticated HTTPS ingress with the app service’s internal port 80. Keep APP_DEBUG false. Set APP_URL to the private HTTPS origin. Scheduler and worker must share the app's configuration.

Supply APP_KEY, POSTGRES_PASSWORD and OWNER_PASSWORD_HASH through Coolify secrets. Generate an application key with php artisan key:generate --show. Generate a password hash locally using a trusted password manager or PHP password_hash with PASSWORD_DEFAULT. Preserve dollar signs when entering the hash. The HTTP Basic username is owner. Without the hash, production web access returns 401. Check that /up responds, the UI challenges anonymous access and the authenticated owner can see the terminal. Use TLS for credentials.

Set the post-deployment command to `php artisan migrate --force` in the `app` service. On the first production start this creates a clean observed schema. Run php artisan db:seed --force for the labeled demo, then php artisan market:archive for the separate observed dataset. Check php artisan schedule:list, the worker logs and the Observed markets ingestion history. No automatic external deployment is configured.

## Provider settings
MARKET_ENABLED enables GGG polling. Historical catch-up is limited to one page every five minutes, with the next boundary check scheduled for five minutes past the next UTC hour. Set MARKET_LEAGUE, MARKET_REFERENCE (upstream currency identifier) and MARKET_CONTACT. NINJA_ENABLED optionally enables ten-minute conditional currency checks and rotating unique checks every sixteen minutes per category. New streams start at the latest completed UTC hour. Existing streams resume their stored cursor. Use market:replay for bounded historical windows. Run community:discover for watched GitHub repositories configured by COMMUNITY_CREATORS. Replace the list with a comma-separated set of owner/repository names.

Use alerts:send --demo for local notification previews with no token. Actual delivery requires TELEGRAM_BOT_TOKEN and TELEGRAM_OWNER_CHAT. Set TELEGRAM_SCHEDULED to enable hourly eligible observed alerts. TELEGRAM_QUIET_START_UTC and TELEGRAM_QUIET_END_UTC specify hours from 0 to 23. Set TELEGRAM_WEBHOOK_SECRET and register the HTTPS /api/telegram/callback URL with Telegram setWebhook using its secret_token parameter. The callback accepts private-chat actions from the configured owner. Only the callback route needs inbound Telegram access.

LOCAL_EXTRACTION_MODEL enables the OpenAI-compatible service on the PHP runtime's own loopback port 11434. No model is downloaded automatically. Default extraction works entirely offline.

TELEGRAM_DAILY_DIGEST enables one eligible-opportunity summary per UTC date when the owner is outside quiet hours. Set MARKET_ITEM_ALIASES to a JSON object mapping source item IDs to names used in creator content.

YOUTUBE_API_KEY and comma-separated YOUTUBE_CHANNELS enable metadata-only discovery every six hours. The adapter inspects up to ten uploads per configured channel per poll. Missing credentials disable the source. Inspect actual response and quota usage before enabling broad watchlists.

Open /operations to verify scheduler and worker heartbeats (stale after three minutes), provider status, failed-job count and UTC AI usage. Start both the scheduler and queue worker in the same cache namespace as the app.

External OpenAI-compatible extraction is opt-in. Configure AI_REMOTE_ENABLED, AI_CHAT_ENDPOINT (HTTPS), AI_MODEL, AI_API_KEY, AI_INPUT_USD_PER_MILLION, AI_OUTPUT_USD_PER_MILLION and AI_DAILY_BUDGET_USD. Use the provider’s current rates, including any model-specific surcharges. The application reserves estimated spend before sending, caps the requested completion at 500 tokens, records reported usage and retains the reservation after ambiguous failures. Actual provider billing depends on its rates. Zero budget disables remote calls. No remote service was called in verification.
