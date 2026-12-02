<?php

use App\Economy\DemoReplay;
use App\Economy\MarketStatistics;
use App\Economy\NotificationPreview;
use App\Economy\PositionBook;
use App\Economy\ResearchModels;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/', function () {
        $quotes = DB::table('quotes')->where(['league' => 'Demo', 'source' => 'fixture'])->orderBy('observed_at')->get();
        $signals = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->leftJoin('signal_evidence', 'signal_evidence.signal_id', '=', 'signals.id')->where(['league' => 'Demo', 'source' => 'fixture'])->select('quotes.*', 'signals.id', 'signals.target', 'signals.status', 'signals.review_at', 'signals.strategy', 'signals.version', 'signal_evidence.reason', 'signal_evidence.url')->orderByDesc('observed_at')->get()->sortByDesc(fn ($s) => $s->target / $s->price)->values();

        $statistics = $quotes->groupBy('item')->map(fn ($rows) => MarketStatistics::window($rows->take(-25)->pluck('price')->all()));
        $models = app(ResearchModels::class);
        $research = ['craft' => $models->craft(5, [[0.5, 2], [0.5, 12]]), 'routes' => $models->cycles([
            ['from' => 'Ex', 'to' => 'A', 'rate' => 2, 'capacity' => 5, 'slippage' => 0.1],
            ['from' => 'A', 'to' => 'Ex', 'rate' => 0.6, 'capacity' => 9, 'slippage' => 0],
        ], 'Ex', 5)];

        return Inertia::render('Terminal', ['statistics' => $statistics, 'research' => $research, 'alerts' => app(NotificationPreview::class)->forDemo(), 'intelligence' => DB::table('intelligence')->where('league', 'Demo')->orderByDesc('published_at')->get(), 'series' => $quotes->groupBy('item'), 'signals' => $signals, 'evaluations' => DB::table('evaluations')->whereIn('signal_id', $signals->pluck('id'))->get(), 'clock' => DemoReplay::END, 'account' => DB::table('accounts')->where('league', 'Demo')->first(), 'trades' => DB::table('trades')->whereIn('signal_id', $signals->pluck('id'))->orderBy('id')->get()]);
    });
    Route::post('/signals/{id}/{action}', function (int $id, string $action) {
        abort_unless(in_array($action, ['queue', 'dismiss', 'release'], true), 404);
        app(PositionBook::class)->change($id, $action);

        return back();
    })->whereNumber('id');

    Route::post('/preferences', function (Request $request) {
        $settings = $request->validate(['max_entry' => 'required|numeric|min:0|max:1000000', 'max_committed' => 'required|numeric|min:0|max:1000000', 'level' => 'required|integer|between:1,100', 'cash' => 'sometimes|required|numeric|decimal:0,4|min:0|max:1000000']);
        DB::transaction(function () use ($settings) {
            DB::table('accounts')->where('league', 'Demo')->lockForUpdate()->first();
            $reserved = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where(['status' => 'Queued', 'source' => 'fixture', 'league' => 'Demo'])->sum('price');
            if (isset($settings['cash']) && $settings['cash'] < $reserved) {
                throw ValidationException::withMessages(['cash' => 'Cash must cover existing reservations.']);
            }
            DB::table('accounts')->where('league', 'Demo')->update($settings);
        });

        return back();
    });
    Route::post('/record/{id}', function (Request $request, int $id) {
        $data = $request->validate(['amount' => 'required|numeric|decimal:0,4|min:0.0001|max:1000000', 'side' => 'required|in:buy,sell']);

        app(PositionBook::class)->change($id, $data['side'], (float) $data['amount']);

        return back();
    })->whereNumber('id');

});

Route::get('/observatory', function (Request $request) {
    $quotes = DB::table('quotes')->where('source', '!=', 'fixture');
    $markets = (clone $quotes)->select('league', 'source', 'denomination')->distinct()->orderBy('league')->get();
    $market = $markets->first(fn ($m) => $m->league === $request->query('league') && $m->source === $request->query('source') && $m->denomination === $request->query('denomination')) ?? $markets->first();
    $wallet = null;
    $items = collect();
    $history = collect();
    $signals = collect();
    if ($market) {
        $wallet = DB::table('accounts')->where('league', PositionBook::accountKey($market))->first();
        $quotes->where((array) $market);
        $items = (clone $quotes)->distinct()->orderBy('item')->pluck('item');
        $item = $items->contains($request->query('item')) ? $request->query('item') : $items->first();
        $history = (clone $quotes)->where('item', $item)->orderByDesc('observed_at')->limit(168)->get()->reverse()->values();
        $signals = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->leftJoin('signal_evidence', 'signal_id', '=', 'signals.id')->where((array) $market)->orderByDesc('observed_at')->orderBy('quotes.item')->select('signals.id', 'item', 'observed_at', 'price', 'target', 'strategy', 'status', 'url', 'reason', 'risk')->paginate(20)->withQueryString();
    }
    $results = DB::table('evaluations')->join('signals', 'signals.id', '=', 'signal_id')->join('quotes', 'quotes.id', '=', 'quote_id')->select('source', 'strategy', 'version', 'hours')->selectRaw('COUNT(*) as samples, AVG(movement) as mean_move, SUM(CASE WHEN target_seen THEN 1 ELSE 0 END) as hits')->groupBy('source', 'strategy', 'version', 'hours')->orderBy('source')->orderBy('hours')->get();

    return view('observatory', compact('results', 'wallet', 'market', 'markets', 'items', 'history', 'signals') + ['content' => DB::table('source_content')->latest('published_at')->limit(10)->get(), 'runs' => DB::table('provider_runs')->latest('id')->limit(5)->get()]);
})->middleware(OwnerAccess::class);

Route::post('/observatory/wallet', function (Request $request) {
    $scope = $request->validate(['league' => 'required|string|max:255', 'source' => 'required|in:ggg-hourly,scout-archive', 'denomination' => 'required|string|max:255']);
    abort_unless(DB::table('quotes')->where($scope)->exists(), 404);
    $data = $request->validate(['cash' => 'required|numeric|decimal:0,4|min:0|max:1000000', 'max_entry' => 'required|numeric|min:0|max:1000000', 'max_committed' => 'required|numeric|min:0|max:1000000']);
    $key = PositionBook::accountKey((object) $scope);
    DB::transaction(function () use ($key, $data, $scope) {
        DB::table('accounts')->insertOrIgnore(['league' => $key, 'level' => 1] + $data);
        DB::table('accounts')->where('league', $key)->lockForUpdate()->first();
        $reserved = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where($scope)->where('status', 'Queued')->sum('price');
        abort_if($data['cash'] < $reserved,422);
        DB::table('accounts')->where('league',$key)->update($data);
    });

    return back();
})->middleware(OwnerAccess::class);
require __DIR__.'/stash.php';
