# Wraeclast Exchange Observatory
Private PoE 2 economy research terminal. The demonstration uses a fixed synthetic league clock, 60 Ex in starting funds and one-unit positions.

## Local demonstration
Use PHP 8.3+ with SQLite, Composer and Node 24.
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

## Verification
```sh
php artisan test
npm run build
npx playwright install chromium
npx playwright test
```
Run the browser test against a seeded local server. TEST_URL and CHROMIUM_PATH override the URL and browser executable.

## Private Compose installation
Set APP_KEY and POSTGRES_PASSWORD in the local environment, then run docker compose up --build -d and docker compose exec app php artisan migrate --seed --force. The app listens on localhost port 8780. Use access control before enabling any external ingress. PostgreSQL holds durable state, with Redis for cache and queues.

## Sources
See docs/research/API_CAPABILITIES.md for the source register. Live capture is experimental and opt-in. The interface uses only fixture history. No game credentials are required.
