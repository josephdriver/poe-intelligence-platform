<?php

use App\Economy\MarketNames;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/intelligence', function () {
    $sources = DB::table('source_content')->latest('published_at')->paginate(20);
    $mentions = DB::table('content_observations')->join('quotes', 'quote_id', '=', 'quotes.id')
        ->whereIn('content_id', $sources->pluck('id'))->orderByDesc('analysed_at')
        ->get(['content_id', 'item', 'league', 'denomination', 'price', 'observed_at', 'excerpt', 'extractor', 'signal_id'])->groupBy('content_id');
    // Attribute a signal once per creator, even when multiple publications mention the same item.
    $attribution = DB::table('content_observations')->join('source_content', 'content_id', '=', 'source_content.id')
        ->whereNotNull('signal_id')->select('creator', 'signal_id')->distinct();
    $metrics = DB::query()->fromSub($attribution, 'a')->join('evaluations as e', 'e.signal_id', '=', 'a.signal_id')
        ->join('signals as s', 's.id', '=', 'a.signal_id')->join('quotes as q', 'q.id', '=', 's.quote_id')
        ->groupBy('creator', 'q.league', 's.version', 'hours')->orderBy('creator')->orderBy('hours')->select('creator', 'q.league', 's.version', 'hours')
        ->selectRaw('COUNT(*) AS samples, SUM(CASE WHEN target_seen THEN 1 ELSE 0 END) AS hits')->get();

    return view('intelligence', compact('sources', 'mentions', 'metrics') + ['labels' => app(MarketNames::class)->all()]);
})->middleware(OwnerAccess::class);
