<?php

use App\Economy\DailyResearch;
use App\Economy\MarketNames;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/daily', function (Request $request, DailyResearch $research) {
    $data = $request->validate(['league' => 'nullable|string|max:255', 'reference' => 'nullable|string|max:255',
        'capital' => 'nullable|numeric|min:0|max:10000000', 'gear_unit' => 'nullable|string|max:255', 'gear_cap' => 'nullable|numeric|min:0|max:10000000',
        'buy' => 'nullable|required_with:sell,units|numeric|gt:0|max:10000000', 'sell' => 'nullable|required_with:buy,units|numeric|gt:0|max:10000000',
        'units' => 'nullable|required_with:buy,sell|integer|min:1|max:1000000', 'costs' => 'nullable|numeric|min:0|max:10000000']);
    $markets = DB::table('quotes')->where('source', 'ggg-hourly')->distinct()->get(['league', 'denomination']);
    $market = $markets->first(fn ($m) => $m->league === ($data['league'] ?? config('market.league')) && $m->denomination === ($data['reference'] ?? config('market.reference'))) ?? $markets->first();
    $labels = app(MarketNames::class)->all();
    $league = $market->league ?? config('market.league');
    $currency = $market->denomination ?? '';
    $capital = $data['capital'] ?? null;
    $screen = $market ? $research->commodities($league, $currency, $capital === null ? INF : (float) $capital) : ['end' => null, 'rows' => []];
    $gearUnits = DB::table('quotes')->where(['source' => 'ninja-unique', 'league' => $league])->distinct()->pluck('denomination');
    $gearUnit = $gearUnits->contains($data['gear_unit'] ?? null) ? $data['gear_unit'] : $gearUnits->first();
    $uniques = $gearUnit ? $research->uniques($league, $gearUnit, $data['gear_cap'] ?? null) : ['prices' => collect(), 'reviews' => collect()];
    $scenario = isset($data['buy'],$data['sell'],$data['units']) ? $research->roundTrip($data['buy'], $data['sell'], $data['units'], $data['costs'] ?? 0) : null;

    return view('daily', compact('labels', 'league', 'currency', 'capital', 'screen', 'gearUnits', 'gearUnit', 'uniques', 'data', 'scenario'));
})->middleware(OwnerAccess::class);
