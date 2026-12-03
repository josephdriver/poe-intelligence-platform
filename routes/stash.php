<?php

use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/stash', function () {
        $assets = DB::table('quotes')->select('item', 'league', 'source', 'denomination')->selectRaw('MAX(id) as id')->groupBy('item', 'league', 'source', 'denomination')->orderBy('league')->orderBy('item')->get();
        $latest = DB::table('quotes as mark')->select('price')->whereColumn(['mark.item' => 'q.item', 'mark.league' => 'q.league', 'mark.source' => 'q.source', 'mark.denomination' => 'q.denomination'])->orderByDesc('mark.observed_at')->limit(1);
        $lots = DB::table('stash_lots as l')->join('quotes as q', 'l.quote_id', '=', 'q.id')->select('l.*', 'q.item', 'q.league', 'q.source', 'q.denomination')->selectSub($latest, 'mark')->orderByDesc('l.id')->paginate(30);
        $sales = DB::table('stash_sales')->join('stash_lots', 'lot_id', '=', 'stash_lots.id')->join('quotes', 'quote_id', '=', 'quotes.id')->select('item', 'denomination', 'stash_sales.quantity', 'proceeds', 'unit_cost', 'recorded_at')->orderByDesc('stash_sales.id')->limit(25)->get();

        $reviews = $lots->getCollection()->mapWithKeys(fn ($lot) => [$lot->id => app(\App\Economy\HoldingReview::class)->assess($lot)]);
        $labels = app(\App\Economy\MarketNames::class)->all();

        return view('stash', compact('assets', 'lots', 'sales', 'reviews', 'labels'));
    });
    Route::post('/stash', function (Request $request) {
        $data = $request->validate(['quote_id' => 'required|integer|exists:quotes,id', 'quantity' => 'required|integer|between:1,1000000', 'unit_cost' => 'nullable|numeric|decimal:0,8|min:0|max:1000000', 'acquired_on' => 'required|date_format:Y-m-d|before_or_equal:today']);
        DB::table('stash_lots')->insert($data + ['remaining' => $data['quantity']]);

        return redirect('/stash');
    });
    Route::post('/stash/{id}/sell', function (Request $request, int $id) {
        $sale = $request->validate(['quantity' => 'required|integer|between:1,1000000', 'proceeds' => 'required|numeric|decimal:0,4|min:0|max:1000000', 'receipt' => 'required|uuid']);
        app(\App\Economy\StashSales::class)->record($id,$sale);

        return redirect('/stash');
    })->whereNumber('id');
});
