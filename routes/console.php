<?php

use App\Economy\ExchangeDigest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;

Artisan::command('market:ingest', function (ExchangeDigest $adapter) {
    $league = config('market.league');
    $reference = config('market.reference');
    $contact = config('market.contact');
    if (! $league || ! $reference || ! $contact) {
        $this->error('Set MARKET_LEAGUE, MARKET_REFERENCE and MARKET_CONTACT.');

        return 1;
    }
    $key = 'exchange:'.hash('sha256', $league.'|'.$reference);
    if (! Cache::add('exchange:request', true, 3600)) {
        $this->info('Hourly cooldown active.');

        return 0;
    }
    $cursor = Cache::get($key);
    $url = 'https://web.poecdn.com/api/currency-exchange/poe2';
    $response = Http::withUserAgent('WraeclastObservatory/0.1 ('.$contact.')')->timeout(20)->get($cursor ? "$url/$cursor" : $url);
    if ($response->status() === 429) {
        Cache::put('exchange:request', true, max(3600, (int) $response->header('Retry-After')));
    }
    $data = $response->throw()->json();
    if (! $cursor) {
        if (! is_int($data['next_change_id'] ?? null)) {
            throw new UnexpectedValueException('Missing initial cursor');
        }
        // The first page does not establish its start time. Begin with the returned cursor.
        $cursor = $data['next_change_id'];
    } else {
        $count = $adapter->store($data, $cursor, $league, $reference);
        $this->info("$count new hourly quotes");
        $cursor = $data['next_change_id'];
    }
    Cache::forever($key, $cursor);
});
if (config('market.enabled')) {
    Schedule::command('market:ingest')->hourly()->withoutOverlapping();
}
