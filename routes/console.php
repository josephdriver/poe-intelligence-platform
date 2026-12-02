<?php

use App\Economy\ExchangeDigest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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
    $count=app(App\Economy\ExchangePoller::class)->poll($league,$reference,$contact);
    $this->info("$count new quotes");
});
if (config('market.enabled')) {
    Schedule::command('market:ingest')->hourly()->withoutOverlapping();
}

Artisan::command('market:archive', function(App\Economy\ScoutArchive $archive) {
    try {
        $count=$archive->download();
        DB::table('provider_runs')->insert(['provider'=>'scout-archive','result'=>'OK','inserted'=>$count,'checked_at'=>now()]);
        $this->info("$count new archived quotes");
    } catch (Throwable $error) {
        DB::table('provider_runs')->insert(['provider'=>'scout-archive','result'=>'Failed','checked_at'=>now()]);
        throw $error;
    }
});
Artisan::command('community:discover', function(App\Economy\CreatorDiscovery $discovery) {
    $failed=false;
    foreach(config('market.creators') as $creator) {
        try { $count=$discovery->discover($creator); $this->info("$creator: $count new releases"); }
        catch(Throwable $e) {report($e); $this->error("Discovery failed for $creator"); $failed=true;}
    }
    return (int)$failed;
});
Schedule::command('community:discover')->everySixHours()->withoutOverlapping();
Artisan::command('alerts:send {--demo}', function(App\Economy\TelegramAlerts $transport,App\Economy\NotificationPreview $preview) {
    foreach($this->option('demo')?$preview->forDemo():$preview->observed() as $alert) $this->line($alert['title'].' · '.$transport->send($alert));
});
Artisan::command('community:analyse', function(App\Economy\CatalystAnalysis $analysis) {
    $count=0;
    foreach(DB::table('source_content')->where('published_at','>=',now()->subDays(2))->cursor() as $content)
        $count+=$analysis->process($content,(string)config('market.league'),'ggg-hourly',now()->toImmutable());
    $this->info("$count new corroborated candidates");
});
Schedule::command('community:analyse')->hourly()->withoutOverlapping();
Schedule::call(fn()=>DB::table('signals')->whereIn('quote_id',DB::table('quotes')->where('source','!=','fixture')->select('id'))->whereIn('status',['Detected','Under validation','Available','Queued'])->where('review_at','<=',now())->update(['status'=>'Expired']))->everyFiveMinutes();
Artisan::command('paper:evaluate',function(App\Economy\PaperEvaluator $paper) {
    foreach(['ggg-hourly','scout-archive'] as $source) $this->info($source.': '.$paper->run($source,now()->toImmutable()));
});
Schedule::command('paper:evaluate')->hourly()->withoutOverlapping();

if(config('market.telegram_scheduled')) Schedule::command('alerts:send')->hourly()->withoutOverlapping();
