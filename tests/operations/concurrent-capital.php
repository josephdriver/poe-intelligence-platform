<?php

use App\Economy\PositionBook;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || DB::getDriverName() !== 'pgsql' || DB::getDatabaseName() !== 'poe_test') {
    throw new RuntimeException('Requires APP_ENV=testing and the isolated PostgreSQL database poe_test.');
}

if (($argv[1] ?? '') === 'worker') {
    touch($argv[4].'.ready.'.$argv[2]);
    $deadline = microtime(true) + 15;
    while (! file_exists($argv[4]) && microtime(true) < $deadline) {
        usleep(10000);
    }
    if (! file_exists($argv[4])) {
        throw new RuntimeException('Timed out waiting for concurrent test.');
    }
    try {
        app(PositionBook::class)->change((int) $argv[2], $argv[3], 6);
    } catch (HttpException $error) {
        if (in_array($error->getStatusCode(), [409, 422], true)) {
            exit(3);
        }
        throw $error;
    }
    exit(0);
}

function contend(array $ids, string $action): void
{
    $gate = sys_get_temp_dir().'/poe-race-'.bin2hex(random_bytes(12));
    $workers = [];
    try {
        foreach ($ids as $idx => $id) {
            // Distinct markers allow two workers to target the same signal.
            $marker = $gate.'-'.$idx;
            $p = new Process([PHP_BINARY, __FILE__, 'worker', (string) $id, $action, $marker]);
            $p->start();
            $workers[] = [$p, $marker, $id];
        }
        $deadline = microtime(true) + 12;
        foreach ($workers as [$p, $marker, $id]) {
            while (! file_exists($marker.'.ready.'.$id) && microtime(true) < $deadline && $p->isRunning()) {
                usleep(10000);
            }
            if (! file_exists($marker.'.ready.'.$id)) {
                throw new RuntimeException('Worker failed to start: '.$p->getErrorOutput());
            }
        }
        foreach ($workers as [, $marker]) {
            touch($marker);
        }
        $codes = [];
        foreach ($workers as [$p]) {
            $codes[] = $p->wait();
            if (! in_array($p->getExitCode(), [0, 3], true)) {
                throw new RuntimeException($p->getOutput().$p->getErrorOutput());
            }
        }
        sort($codes);
        if ($codes !== [0, 3]) {
            throw new RuntimeException('Expected one accepted and one refused action.');
        }
    } finally {
        foreach ($workers as [$p, $marker, $id]) {
            $p->stop();
            foreach ([$marker, $marker.'.ready.'.$id] as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        }
    }
}

$scope = ['league' => 'concurrency-'.bin2hex(random_bytes(8)), 'source' => 'ggg-hourly', 'denomination' => 'Ex'];
$key = PositionBook::accountKey((object) $scope);
DB::table('accounts')->insert(['league' => $key, 'cash' => 10, 'max_entry' => 10, 'max_committed' => 10, 'level' => 1]);
$ids = [];
try {
    foreach (['A','B'] as $item) {
        $quote = DB::table('quotes')->insertGetId($scope + ['item' => $item, 'price' => 6, 'category' => 'Currency', 'observed_at' => now()]);
        $ids[] = DB::table('signals')->insertGetId(['quote_id' => $quote, 'strategy' => 'Test', 'version' => '1', 'target' => 8, 'review_at' => now()->addHour()]);
    }
    contend($ids, 'queue');
    $queued = DB::table('signals')->whereIn('id', $ids)->where('status', 'Queued')->sole();
    contend([$queued->id, $queued->id], 'buy');
    if (DB::table('trades')->whereIn('signal_id', $ids)->count() !== 1 || (float) DB::table('accounts')->where('league', $key)->value('cash') !== 4.0) {
        throw new RuntimeException('Concurrent fills did not preserve cash and ledger.');
    }
    echo "Passed competing reservations and simultaneous purchases on PostgreSQL.\n";
} finally {
    DB::table('trades')->whereIn('signal_id', $ids)->delete();
    DB::table('signals')->whereIn('id', $ids)->delete();
    DB::table('quotes')->where($scope)->delete();
    DB::table('accounts')->where('league', $key)->delete();
}
