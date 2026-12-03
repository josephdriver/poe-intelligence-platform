<?php

use App\Economy\DemoReplay;
use App\Economy\MarketBrief;
use App\Economy\MarketNames;
use App\Economy\MarketStatistics;
use App\Economy\NotificationPreview;
use App\Economy\PositionBook;
use App\Economy\ReforgeComparison;
use App\Economy\ResearchModels;
use App\Economy\WalletSummary;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/practice', fn (App\Economy\PracticeStash $practice) => view('practice', $practice->evaluate()));
    Route::get('/{demo?}', function () {
        if (request()->is('/') && DB::table('quotes')->where('source', '!=', 'fixture')->exists()) {
            return redirect('/observatory');
        }
        $quotes = DB::table('quotes')->where(['league' => 'Demo', 'source' => 'fixture'])->orderBy('observed_at')->get();
        $signals = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->leftJoin('signal_evidence', 'signal_evidence.signal_id', '=', 'signals.id')->where(['league' => 'Demo', 'source' => 'fixture'])->select('quotes.*', 'signals.id', 'signals.target', 'signals.status', 'signals.review_at', 'signals.strategy', 'signals.version', 'signal_evidence.reason', 'signal_evidence.url')->orderByDesc('observed_at')->get()->sortByDesc(fn ($s) => $s->target / $s->price)->values();

        $statistics = $quotes->groupBy('item')->map(fn ($rows) => MarketStatistics::window($rows->take(-25)->pluck('price')->all()));
        $models = app(ResearchModels::class);
        $research = ['craft' => $models->craft(5, [[0.5, 2], [0.5, 12]]), 'routes' => $models->cycles([
            ['from' => 'Ex', 'to' => 'A', 'rate' => 2, 'capacity' => 5, 'slippage' => 0.1],
            ['from' => 'A', 'to' => 'Ex', 'rate' => 0.6, 'capacity' => 9, 'slippage' => 0],
        ], 'Ex', 5)];

        return Inertia::render('Terminal', ['statistics' => $statistics, 'research' => $research, 'alerts' => app(NotificationPreview::class)->forDemo(), 'intelligence' => DB::table('intelligence')->where('league', 'Demo')->orderByDesc('published_at')->get(), 'series' => $quotes->groupBy('item'), 'signals' => $signals, 'evaluations' => DB::table('evaluations')->whereIn('signal_id', $signals->pluck('id'))->get(), 'clock' => DemoReplay::END, 'account' => DB::table('accounts')->where('league', 'Demo')->first(), 'trades' => DB::table('trades')->whereIn('signal_id', $signals->pluck('id'))->orderBy('id')->get()]);
    })->where('demo', 'demo');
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
    $markets = (clone $quotes)->select('league', 'source', 'denomination')->groupBy('league', 'source', 'denomination')->orderByRaw('MAX(observed_at) DESC')->get();
    $market = $markets->first(fn ($m) => $m->league === $request->query('league') && $m->source === $request->query('source') && $m->denomination === $request->query('denomination')) ?? $markets->first(fn ($m) => $m->league === config('market.league') && $m->source === 'ggg-hourly') ?? $markets->first();
    $request->validate(['route_capital'=>'sometimes|integer|between:1,1000000','route_slippage'=>'sometimes|numeric|between:0,99']);
    $routeCapital=(int)$request->query('route_capital',10);
    $routeSlippage=(float)$request->query('route_slippage',1);
    $conversions=$market?app(App\Economy\ConversionAnalysis::class)->compare($market,$routeCapital,$routeSlippage/100):[];
    $filters = $request->validate([
        'strategy' => 'nullable|string|max:120', 'status' => 'nullable|in:Under validation,Available,Queued,Executed,Dismissed,Expired,Closed,Invalidated',
        'capital' => 'nullable|numeric|min:0|max:1000000', 'review' => 'nullable|in:1,6,24',
    ]);
    $strategies = collect();
    $wallet = null;
    $labels = app(MarketNames::class)->all();
    $unit = $labels[$market->denomination ?? ''] ?? ($market->denomination ?? '');
    $summary = null;
    $brief = [];
    $items = collect();
    $history = collect();
    $benchmark = null;
    $relative = null;
    $signals = collect();
    $crafts = $market ? app(ReforgeComparison::class)->forMarket($market) : [];
    if ($market) {
        $wallet = DB::table('accounts')->where('league', PositionBook::accountKey($market))->first();
        $summary = $wallet ? app(WalletSummary::class)->forMarket($market, $wallet) : null;
        $brief = app(MarketBrief::class)->candidates($market, $summary);
        $quotes->where((array) $market);
        $items = (clone $quotes)->distinct()->orderBy('item')->pluck('item');
        $item = $items->contains($request->query('item')) ? $request->query('item') : ($brief[0]['item'] ?? $items->first());
        $history = (clone $quotes)->where('item', $item)->orderByDesc('observed_at')->limit(168)->get()->reverse()->values();
        if ($market->source === 'ggg-hourly' && $items->contains($request->query('benchmark')) && $request->query('benchmark') !== $item && $history->isNotEmpty()) {
            $benchmark = $request->query('benchmark');
            $relative = app(\App\Economy\RelativeMarket::class)->compare($history->last(), $benchmark);
        }
        $signalQuery = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->where((array) $market);
        $strategies = (clone $signalQuery)->distinct()->orderBy('strategy')->pluck('strategy');
        $signals = $signalQuery->leftJoin('signal_evidence', 'signal_id', '=', 'signals.id')
            ->when($filters['strategy'] ?? null, fn ($q, $v) => $q->where('strategy', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when(isset($filters['capital']), fn ($q) => $q->where('price', '<=', $filters['capital']))
            ->when($filters['review'] ?? null, fn ($q, $v) => $q->whereBetween('review_at', [now(), now()->addHours((int) $v)]))
            ->orderByRaw("CASE WHEN status IN ('Queued','Executed') THEN 0 WHEN status IN ('Available','Under validation') AND review_at > ? THEN 1 ELSE 2 END", [now()])->when($summary, fn ($q) => $q->orderByRaw('CASE WHEN price <= ? THEN 0 ELSE 1 END', [$summary['entry_limit']]))->orderByDesc('observed_at')->orderByRaw('target * 1.0 / price DESC')->orderBy('quotes.item')->select('signals.id', 'review_at', 'item', 'observed_at', 'price', 'target', 'strategy', 'status', 'url', 'reason', 'risk')->paginate(20)->withQueryString();
    }
    $results = DB::table('evaluations')->join('signals', 'signals.id', '=', 'signal_id')->join('quotes', 'quotes.id', '=', 'quote_id')->select('source', 'league', 'origin', 'strategy', 'version', 'hours')->selectRaw('COUNT(*) as samples, AVG(adverse) as adverse, SUM(CASE WHEN within_entry_limit THEN 1 ELSE 0 END) as within_limit, COUNT(within_entry_limit) as priced_entries, AVG(movement) as mean_move, SUM(CASE WHEN target_seen THEN 1 ELSE 0 END) as hits')->groupBy('source', 'league', 'origin', 'strategy', 'version', 'hours')->orderBy('source')->orderBy('hours')->get();

    return view('observatory', compact('benchmark', 'relative', 'filters', 'strategies', 'routeCapital','routeSlippage','conversions','brief', 'summary', 'crafts', 'labels', 'unit', 'results', 'wallet', 'market', 'markets', 'items', 'history', 'signals') + ['content' => DB::table('source_content')->latest('published_at')->limit(10)->get(), 'runs' => DB::table('provider_runs')->latest('id')->limit(5)->get()]);
})->middleware(OwnerAccess::class);

Route::post('/observatory/wallet', function (Request $request) {
    $scope = $request->validate(['league' => 'required|string|max:255', 'source' => 'required|in:ggg-hourly,scout-archive', 'denomination' => 'required|string|max:255']);
    abort_unless(DB::table('quotes')->where($scope)->exists(), 404);
    $data = $request->validate(['cash' => 'required|numeric|decimal:0,4|min:0|max:1000000', 'max_entry' => 'required|numeric|min:0|max:1000000', 'max_committed' => 'required|numeric|min:0|max:1000000', 'position_percent' => 'sometimes|required|integer|between:1,100',
        'rank_by'=>'sometimes|required|in:gap,capital,turnover,freshness','minimum_units'=>'sometimes|required|integer|between:0,1000000000','require_source'=>'sometimes|required|boolean']);
    $key = PositionBook::accountKey((object) $scope);
    DB::transaction(function () use ($key, $data, $scope) {
        DB::table('accounts')->insertOrIgnore(['league' => $key, 'level' => 1] + $data);
        DB::table('accounts')->where('league', $key)->lockForUpdate()->first();
        $reserved = DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where($scope)->where('status', 'Queued')->sum('price');
        abort_if($data['cash'] < $reserved, 422);
        DB::table('accounts')->where('league', $key)->update($data);
    });

    return back();
})->middleware(OwnerAccess::class);
require __DIR__.'/opportunities.php';
require __DIR__.'/markets.php';
require __DIR__.'/stash.php';
require __DIR__.'/farming.php';
Route::get('/operations', fn (App\Economy\Operations $operations)=>view('operations',$operations->snapshot()))->middleware(OwnerAccess::class);
require __DIR__.'/intelligence.php';
require __DIR__.'/daily.php';
require __DIR__.'/drops.php';
require __DIR__.'/build-watch.php';
