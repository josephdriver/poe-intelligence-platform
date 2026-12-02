<?php

use App\Economy\DropPlanner;
use App\Economy\MarketBrief;
use App\Economy\MarketNames;
use App\Economy\PositionBook;
use App\Economy\WalletSummary;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/drops/{id}', function (int $id, Request $request, DropPlanner $planner) {
    $quote = DB::table('quotes')->where('id', $id)->where('source', '!=', 'fixture')->firstOrFail();
    $data = $request->validate(['lot' => 'nullable|integer', 'units' => 'nullable|integer|between:1,1000000', 'keep' => 'nullable|integer|between:0,1000000', 'bench' => 'nullable|boolean', 'cash' => 'nullable|numeric|min:0|max:10000000', 'save' => 'nullable|numeric|min:0|max:10000000']);
    $lot = isset($data['lot']) ? DB::table('stash_lots')->where(['id' => $data['lot'], 'quote_id' => $id])->firstOrFail() : null;
    $units = (int) ($data['units'] ?? $lot?->remaining ?? 1);
    $keep = (int) ($data['keep'] ?? 0);
    if (($lot && $units > $lot->remaining) || $keep > $units) {
        abort(422, 'Choose a quantity within this holding and reserve at most that quantity.');
    }
    $free = $units - $keep;
    $bench = $request->boolean('bench');
    $plan = $planner->compare($quote, $free, $bench);
    $labels = app(MarketNames::class)->all();
    $history = url('/observatory').'?'.http_build_query(['league' => $quote->league, 'source' => $quote->source, 'denomination' => $quote->denomination, 'item' => $quote->item]);
    $currencyMatch = ['divine' => 'Metadata/Items/Currency/CurrencyModValues', 'exalted' => 'Metadata/Items/Currency/CurrencyAddModToRare', 'chaos' => 'Metadata/Items/Currency/CurrencyRerollRare'];
    $currencyQuote = DB::table('quotes')->where(['league' => $quote->league, 'source' => 'ggg-hourly', 'item' => $currencyMatch[$quote->denomination] ?? $quote->denomination])->where('observed_at', '>=', now()->subHours(2))->latest('observed_at')->value('id');
    $cash = $data['cash'] ?? null;
    $save = $data['save'] ?? 0;
    $ideas = [];
    $limit = null;
    if ($cash !== null && $quote->source === 'ggg-hourly') {
        abort_if($save > $cash, 422, 'Reserve cannot exceed confirmed cash.');
        $market = (object) ['league' => $quote->league, 'source' => $quote->source, 'denomination' => $quote->denomination];
        $wallet = DB::table('accounts')->where('league', PositionBook::accountKey($market))->first();
        $summary = $wallet ? app(WalletSummary::class)->forMarket($market, $wallet) : [];
        $limit = min($cash - $save, $summary['entry_limit'] ?? INF);
        $summary['entry_limit'] = $limit;
        $ideas = collect(app(MarketBrief::class)->candidates($market, $summary))
            ->where('affordable', true)->where('item', '!=', $quote->item)->take(3);
    }

    return view('drop', compact('cash', 'save', 'limit', 'ideas', 'quote', 'lot', 'units', 'keep', 'free', 'bench', 'plan', 'labels', 'history', 'currencyQuote'));
})->whereNumber('id')->middleware(OwnerAccess::class);
