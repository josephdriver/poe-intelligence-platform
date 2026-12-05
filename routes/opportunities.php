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
        ->where('signal_id', $id)->orderBy('published_at')->get(['creator', 'url', 'excerpt', 'extractor', 'published_at']);
    $fills = DB::table('trades')->where('signal_id', $id)->orderBy('id')->get();
    $labels = app(MarketNames::class)->all();

    $ordered = app(App\Economy\OrderedExchangeOutcome::class)->forSignal($signal, now()->toImmutable());
    $review = App\Economy\ResearchReview::latest($id);
    return view('opportunity', compact('ordered', 'review', 'mentions', 'signal', 'current', 'scope', 'evidence', 'evaluations', 'fills', 'labels'));
})->whereNumber('id')->middleware(OwnerAccess::class);

Route::get('/queue', function () {
    $positions = DB::table('signals')->join('quotes as q', 'quote_id', '=', 'q.id')
        ->where('q.source', '!=', 'fixture')->whereIn('status', ['Queued', 'Executed'])
        ->orderBy('review_at')->select(['signals.id','strategy','review_at','status','price','target','item','league','source','denomination','observed_at'])->get();
    $entries = DB::table('trades')->whereIn('signal_id', $positions->pluck('id'))->where('side','buy')->pluck('amount','signal_id');
    return view('queue', ['positions'=>$positions,'entries'=>$entries,'labels'=>app(MarketNames::class)->all()]);
})->middleware(OwnerAccess::class);
