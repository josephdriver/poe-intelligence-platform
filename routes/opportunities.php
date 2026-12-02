<?php

use App\Economy\MarketNames;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/opportunities/{id}', function (int $id) {
    $signal = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')
        ->where('signals.id', $id)->where('source', '!=', 'fixture')->firstOrFail(['quotes.*', 'signals.*']);
    $scope = ['league' => $signal->league, 'source' => $signal->source, 'denomination' => $signal->denomination];
    $current = DB::table('quotes')->where($scope)->where('item', $signal->item)->latest('observed_at')->first();
    $evidence = DB::table('signal_evidence')->where('signal_id', $id)->get();
    $evaluations = DB::table('evaluations')->where('signal_id', $id)->orderBy('hours')->get();
    $mentions = DB::table('content_observations')->join('source_content', 'content_id', '=', 'source_content.id')
        ->where('signal_id', $id)->orderBy('published_at')->get(['creator', 'url', 'excerpt', 'published_at']);
    $fills = DB::table('trades')->where('signal_id', $id)->orderBy('id')->get();
    $labels = app(MarketNames::class)->all();

    return view('opportunity', compact('mentions', 'signal', 'current', 'scope', 'evidence', 'evaluations', 'fills', 'labels'));
})->whereNumber('id')->middleware(OwnerAccess::class);
