<?php

use App\Economy\CatalystAnalysis;
use App\Economy\CreatorDiscovery;
use App\Economy\ExchangeHistory;
use App\Economy\ExchangePoller;
use App\Economy\MarketNames;
use App\Economy\NinjaOverview;
use App\Economy\NotificationPreview;
use App\Economy\PaperEvaluator;
use App\Economy\ScoutArchive;
use App\Economy\TelegramAlerts;
use App\Economy\YouTubeDiscovery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('market:ingest', function (ExchangePoller $poller) {
    $league = config('market.league');
    $reference = config('market.reference');
    $contact = config('market.contact');
    if (! $league || ! $reference || ! $contact) {
        $this->error('Set MARKET_LEAGUE, MARKET_REFERENCE and MARKET_CONTACT.');

        return 1;
    }
    $count = $poller->poll($league, $reference, $contact);
    $this->info("$count new quotes");
});
if (config('market.enabled')) {
    Schedule::command('market:ingest')->everyFiveMinutes()->withoutOverlapping();
}

Artisan::command('market:archive', function (ScoutArchive $archive) {
    try {
        $count = $archive->download();
        DB::table('provider_runs')->insert(['provider' => 'scout-archive', 'result' => 'OK', 'inserted' => $count, 'checked_at' => now()]);
        $this->info("$count new archived quotes");
    } catch (Throwable $error) {
        DB::table('provider_runs')->insert(['provider' => 'scout-archive', 'result' => 'Failed', 'checked_at' => now()]);
        throw $error;
    }
});
Artisan::command('community:discover', function (CreatorDiscovery $discovery) {
    $failed = false;
    foreach (config('market.creators') as $creator) {
        try {
            $count = $discovery->discover($creator);
            $this->info("$creator: $count new releases");
            $changes=$discovery->discover($creator,true);
            $this->info("$creator: $changes new merged planner changes");
        } catch (Throwable $e) {
            report($e);
            $this->error("Discovery failed for $creator");
            $failed = true;
        }
    }

    return (int) $failed;
});
Schedule::command('community:discover')->everySixHours()->withoutOverlapping();
Artisan::command('alerts:send {--demo}', function (TelegramAlerts $transport, NotificationPreview $preview) {
    foreach ($this->option('demo') ? $preview->forDemo() : $preview->observed() as $alert) {
        $this->line($alert['title'].' · '.$transport->send($alert));
    }
});
Artisan::command('community:analyse', function (CatalystAnalysis $analysis) {
    $count = 0;
    foreach (DB::table('source_content')->where('published_at', '>=', now()->subDays(2))->cursor() as $content) {
        $count += $analysis->process($content, (string) config('market.league'), 'ggg-hourly', now()->toImmutable());
    }
    $this->info("$count new corroborated candidates");
});
Schedule::command('community:analyse')->hourly()->withoutOverlapping();
Schedule::call(fn () => DB::table('signals')->whereIn('quote_id', DB::table('quotes')->where('source', '!=', 'fixture')->select('id'))->whereIn('status', ['Detected', 'Under validation', 'Available', 'Queued'])->where('review_at', '<=', now())->update(['status' => 'Expired']))->everyFiveMinutes();
Artisan::command('paper:evaluate', function (PaperEvaluator $paper) {
    foreach (['ggg-hourly', 'scout-archive'] as $source) {
        $this->info($source.': '.$paper->run($source, now()->toImmutable()));
    }
});
Schedule::command('paper:evaluate')->hourly()->withoutOverlapping();

if (config('market.telegram_scheduled')) {
    Schedule::command('alerts:send')->hourly()->withoutOverlapping();
}
Artisan::command('market:ninja', function (NinjaOverview $provider) {
    if (! config('market.league') || ! config('market.contact')) {
        $this->error('Set MARKET_LEAGUE and MARKET_CONTACT.');

        return 1;
    }
    $count = $provider->poll(config('market.league'), 'Currency', config('market.contact'));
    $this->info("$count new currency snapshots");
});
if (config('market.ninja_enabled')) {
    Schedule::command('market:ninja')->hourly()->withoutOverlapping();
}
Artisan::command('alerts:digest', function (TelegramAlerts $telegram, NotificationPreview $preview) {
    $this->line($telegram->digest($preview->observed()));
});
if (config('market.telegram_digest')) {
    Schedule::command('alerts:digest')->hourly()->withoutOverlapping();
}
Artisan::command('community:youtube', function (YouTubeDiscovery $provider) {
    $key = config('market.youtube_key');
    DB::table('source_content')->where('creator', 'like', 'youtube:%')->where('published_at', '<', now()->subDays(28))->delete();
    if (! $key) {
        $this->info('YouTube metadata collection disabled.');

        return 0;
    }
    $failed = false;
    foreach (config('market.youtube_channels') as $channel) {
        try {
            $count = $provider->poll($channel, $key);
            $this->info("$channel: $count recent videos");
        } catch (Throwable $e) {
            $this->error("YouTube discovery failed for $channel");
            $failed = true;
        }
    }

    return (int) $failed;
});
Schedule::command('community:youtube')->everySixHours()->withoutOverlapping();

Artisan::command('market:replay {from : UTC Unix timestamp} {hours} {league} {reference}', function (ExchangeHistory $history) {
    $contact = config('market.contact');
    if (! $contact) {
        $this->error('Set MARKET_CONTACT before requesting historical data.');

        return 1;
    }
    $count = $history->replay((int) $this->argument('from'), (int) $this->argument('hours'), $this->argument('league'), $this->argument('reference'), $contact);
    $this->info("$count new official hourly quotes");
});
Artisan::command('market:names', function (MarketNames $names) {
    $this->info($names->import().' published currency names available');
});
Schedule::call(fn()=>App\Economy\Operations::heartbeat('scheduler'))->everyMinute();

Artisan::command('market:uniques', function (App\Economy\UniqueOverview $provider) {
    $failed = false;
    foreach ($provider::TYPES as $type) {
        try {
            $this->info($type.' '.$provider->poll((string)config('market.league'), $type, (string)config('market.contact')));
        } catch (Throwable $error) {
            $this->error($type.' '.$error->getMessage());
            $failed = true;
        }
    }
    return (int)$failed;
});
if (config('market.ninja_enabled')) {
    Schedule::command('market:uniques')->everySixHours()->withoutOverlapping();
}
