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
    foreach ($this->option('demo') ? $preview->forDemo() : $preview->observed(true) as $alert) {
        if (!$this->option('demo') && DB::table('session_briefs')->where('league',$alert['league'])->exists()) continue;
        $this->line($alert['title'].' · '.$transport->send($alert));
    }
});
Artisan::command('community:analyse', function (CatalystAnalysis $analysis) {
    $count = 0;
    foreach (DB::table('source_content')->where('creator','not like','guide-feed:%')->where('published_at', '>=', now()->subDays(2))->cursor() as $content) {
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
    Schedule::command('market:ninja')->everyTenMinutes()->withoutOverlapping();
}
Artisan::command('alerts:digest', function (TelegramAlerts $telegram, NotificationPreview $preview) {
    $sessionLeagues=DB::table('session_briefs')->pluck('league');
    $this->line($telegram->digest(array_values(array_filter($preview->observed(true),fn($alert)=>!$sessionLeagues->contains($alert['league'])))));
});
if (config('market.telegram_digest')) {
    Schedule::command('alerts:digest')->hourly()->withoutOverlapping();
}
Artisan::command('community:youtube', function (YouTubeDiscovery $provider) {
    $key = config('market.youtube_key');
    DB::table('source_content')->where('creator', 'like', 'youtube:%')->where('published_at', '<', now()->subDays(28))->delete();
    if (! config('market.youtube_channels')) {
        $this->info('No YouTube channels configured.');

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

Artisan::command('market:uniques {--scheduled}', function (App\Economy\UniqueOverview $provider) {
    $failed = false;
    $types=$provider::TYPES;
    if ($this->option('scheduled')) {
        $slot=intdiv(now('UTC')->timestamp,120) % count($types);
        $types=[$types[$slot]];
    }
    foreach ($types as $type) {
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
    Schedule::command('market:uniques --scheduled')->everyTwoMinutes()->withoutOverlapping();
}

Artisan::command('guides:import {file}', function (App\Economy\BuildResearch $research) {
    $path=$this->argument('file');
    if (!is_file($path) || filesize($path)>1000000) { $this->error('Choose a local JSON guide reference file under 1 MB.'); return 1; }
    $rows=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
    if (!is_array($rows) || !array_is_list($rows)) { $this->error('Expected a list of guide references.'); return 1; }
    DB::transaction(function() use($rows,$research) {foreach($rows as $row) $research->record($row);});
    $this->info(count($rows).' guide dependencies processed.');
});
Artisan::command('alerts:session {--preview}',function(App\Economy\SessionBrief $brief,TelegramAlerts $telegram){
    $s=DB::table('session_briefs')->where('league',config('market.league'))->first();
    if (!$s) { $this->line('Set play nights, timezone and spending limit in Build watch.'); return; }
    $now=now()->toImmutable();
    if (!$this->option('preview') && !$brief->due($s,$now)) return;
    $changes = $telegram->guideChanges($s->league, true, (bool) $this->option('preview'));
    foreach ($changes as $line) $this->line($line);
    $lines=$brief->lines($s);
    if ($this->option('preview')) { $this->line(implode("\n",$lines) ?: 'No eligible leads for this session.'); return; }
    $this->line($telegram->session($s->league,$now->setTimezone($s->timezone)->toDateString(),$lines));
});
if (config('market.telegram_scheduled')) Schedule::command('alerts:session')->everyFifteenMinutes()->withoutOverlapping();
Artisan::command('guides:evaluate',fn(App\Economy\BuildResearch $research)=>$research->evaluate((string)config('market.league')));
Schedule::command('guides:evaluate')->hourly()->withoutOverlapping();
Artisan::command('guides:discover',function(App\Economy\GuideFeeds $feeds){
    $failed=false;
    foreach(config('market.guide_feeds') as $url){
        try { $this->line($feeds->poll($url).' new publisher feed entries'); }
        catch(Throwable $e){ $this->error($e->getMessage()); $failed=true; }
    }
    if(!config('market.guide_feeds')) $this->line('No permitted publisher feeds configured.');
    return (int)$failed;
});
if(config('market.guide_feeds')) Schedule::command('guides:discover')->everySixHours()->withoutOverlapping();

Artisan::command('practice:evaluate', function (App\Economy\PracticeStash $practice) {
    $this->line(json_encode($practice->evaluate(), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
});

Artisan::command('research:inbox', function (App\Economy\ResearchReview $review) {
    $this->line(json_encode((object) $review->pending(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
});

Artisan::command('research:review', function (App\Economy\ResearchReview $review) {
    $json = stream_get_contents(STDIN, 8193);
    if (strlen($json) > 8192) {
        $this->error('Review exceeds 8 KiB.');
        return 1;
    }
    $review->record(json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    $this->info('Review recorded.');
});

Artisan::command('alerts:guide-changes {--preview}', function (TelegramAlerts $telegram) {
    $league = (string) config('market.league');
    $preview = (bool) $this->option('preview');
    $lines = $telegram->guideChanges($league, false, $preview);
    if (! $preview && DB::table('session_briefs')->where('league', $league)->exists()) {
        array_push($lines, ...$telegram->guideChanges($league, true, false, true));
    }
    foreach ($lines as $line) {
        $this->line($line);
    }
});
if (config('market.telegram_scheduled')) {
    Schedule::command('alerts:guide-changes')->everyMinute()->withoutOverlapping();
}

Artisan::command('research:passages', function (App\Economy\SourcePassages $passages) {
    DB::table('source_content')->where(fn ($query) => $query->where('creator', 'like', 'youtube:%')->orWhere('creator', 'like', 'guide-feed:%'))
        ->where('published_at', '>=', now()->subDays(28))->orderBy('id')->eachById(function ($source) use ($passages) {
            $passages->refresh($source->id);
        });
});
Schedule::command('research:passages')->hourly()->withoutOverlapping();

// Remove short-lived album metadata even after the intake flag is disabled.
Schedule::call(fn () => app(\App\Economy\TelegramBugReportIntake::class)->purgeExpired())->name('telegram-bug-report-purge')->hourly()->withoutOverlapping();

Artisan::command('companion:character-probe {game} {league} {character} {--user-agent=} {--save-level : Save the retrieved level to a matching PoE 1 companion profile}', function (App\Economy\CharacterSnapshotReader $reader) {
    if (! $this->input->isInteractive() || ! stream_isatty(STDIN) || ! $this->option('user-agent')) {
        $this->error('Use an interactive terminal and supply the registered OAuth User-Agent; do not pass a token on the command line.');

        return 1;
    }

    $token = (string) $this->secret('Authorised GGG access token (input is hidden)', false);
    try {
        $snapshot = $reader->snapshot((string) $this->argument('game'), (string) $this->argument('league'), (string) $this->argument('character'), $token, (string) $this->option('user-agent'));
    } catch (InvalidArgumentException | RuntimeException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    if ($this->option('save-level')) {
        if (! app(App\Economy\Poe1PlaySession::class)->saveCapturedLevel($snapshot)) {
            $this->error('A matching saved PoE 1 character and a valid returned level are required.');
            return 1;
        }
    }

    $this->line(json_encode([
        'game' => $snapshot['game'], 'league' => $snapshot['league'], 'level' => $snapshot['level'],
        'retrieved_at' => $snapshot['retrieved_at'], 'provider_observed_at' => null, 'bag_status' => $snapshot['bag_status'],
        'bag_item_entries' => $snapshot['bag'] === null ? null : count($snapshot['bag']),
        'equipment_item_entries' => $snapshot['equipment'] === null ? null : count($snapshot['equipment']),
        'skill_item_entries' => $snapshot['skills'] === null ? null : count($snapshot['skills']),
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
});

Artisan::command('companion:loot-filter {--rare-tier=4} {--unique-base=*} {--prepend}', function (App\Economy\Poe2LootWatch $loot) {
    $tier = (string) $this->option('rare-tier');
    if (! in_array($tier, ['4', '5'], true)) {
        $this->error('Use --rare-tier=4 or --rare-tier=5.');

        return 1;
    }

    try {
        $filter = $loot->filter((array) $this->option('unique-base'), (int) $tier, (bool) $this->option('prepend'));
    } catch (InvalidArgumentException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $this->output->getOutput()->write($filter, false, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
});

Artisan::command('companion:loot-plan {manifest} {--previous=} {--filter-only}', function (App\Economy\Poe2LootPlan $planner) {
    $load = function (string $path): array {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > 65536) {
            throw new InvalidArgumentException('Choose a readable local JSON file under 64 KiB.');
        }
        $json = file_get_contents($path, false, null, 0, 65537);
        if ($json === false || strlen($json) > 65536 || ! is_array($data = json_decode($json, true, 20, JSON_THROW_ON_ERROR))) {
            throw new InvalidArgumentException('Expected a JSON object.');
        }

        return $data;
    };
    try {
        $manifest = $load((string) $this->argument('manifest'));
        $previous = $this->option('previous') ? $load((string) $this->option('previous')) : null;
        $result = $planner->preview($manifest, $previous['snapshot'] ?? $previous);
        if ($this->option('filter-only') && $result['market_origin'] === 'fixture') {
            $this->error('Synthetic market plans are review-only; no installable prefix was exported.');

            return 1;
        }
        $out = $this->option('filter-only') ? $result['filter_prefix'] : json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    } catch (InvalidArgumentException | JsonException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    $this->output->getOutput()->write($out, false, \Symfony\Component\Console\Output\OutputInterface::OUTPUT_RAW);
});

Artisan::command('companion:poe1-leagues', function (App\Economy\Poe1LeagueCapture $capture) {
    try {
        $this->table(['League ID', 'Name'], $capture->capture());
    } catch (\Exception $e) {
        $this->error('League discovery failed. '.$e->getMessage());
        return 1;
    }
})->purpose('Capture public PoE 1 league metadata once');

Artisan::command('companion:poe1-guide-review {--reply= : Checked guide URL and fit, or why no current guide fits}', function () {
    $query = DB::table('companion_play_sessions')->where([
        'owner' => 'telegram', 'game' => 'poe1', 'league' => config('build_companion.poe1.league'), 'lookup_approved' => true,
    ]);
    $session = $query->first();
    if (!$session) {
        $this->info('No approved request in the current session.');
        return;
    }
    $this->line($session->lookup_request);
    if ($this->option('reply') !== null) {
        $reply = trim($this->option('reply'));
        if ($reply === '' || mb_strlen($reply) > 1500) {
            $this->error('Use a review of 1–1500 characters.');
            return 1;
        }
        $query->where('lookup_request', $session->lookup_request)->update(['lookup_result' => $reply]);
        $this->info('Review ready. Ask the bot “any update?”.');
    }
});

Artisan::command('companion:poe1-market {league} {kind}', function (App\Economy\TownCompanion $town) {
    $count = $town->capture($this->argument('league'), $this->argument('kind'));
    $this->info("Stored {$count} public market observations.");
})->purpose('Capture a single PoE 1 overview for the private town planner');

Artisan::command('companion:bug-handoff {reference}', function (App\Economy\TelegramBugReportIntake $intake) {
    $payload = $intake->handoff($this->argument('reference'));
    if (! $payload) {
        $this->error('No eligible current report. Human review is required.');
        return 1;
    }
    $this->line(json_encode($payload, JSON_THROW_ON_ERROR));
})->purpose('Emit only the fixture and category for an isolated bug rehearsal');

Artisan::command('companion:stash-review {league} {tabs*} {--user-agent=}', function (App\Economy\Poe1StashReader $reader, App\Economy\StashReview $review) {
    $agent = (string) $this->option('user-agent');
    $token = $this->secret('Approved PoE 1 account:stashes token');
    $review->save($reader->snapshot($this->argument('league'), $this->argument('tabs'), (string) $token, $agent));
    $this->info('Saved the time-limited selected-tab review for the owner.');
})->purpose('Prepare a private review from a one-shot authorised PoE 1 stash read');
