<?php

use App\Economy\DemoReplay;
use App\Economy\NotificationPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $quotes = DB::table('quotes')->where(['league' => 'Demo', 'source' => 'fixture'])->orderBy('observed_at')->get();
    $signals = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where(['league' => 'Demo', 'source' => 'fixture'])->select('quotes.*', 'signals.id', 'signals.target', 'signals.status', 'signals.review_at', 'signals.strategy', 'signals.version')->orderByDesc('observed_at')->get()->sortByDesc(fn ($s) => $s->target / $s->price)->values();

    $statistics=$quotes->groupBy('item')->map(fn($rows)=>App\Economy\MarketStatistics::window($rows->take(-25)->pluck('price')->all()));
    $models=app(App\Economy\ResearchModels::class);
    $research=['craft'=>$models->craft(5,[[0.5,2],[0.5,12]]),'routes'=>$models->cycles([
        ['from'=>'Ex','to'=>'A','rate'=>2,'capacity'=>5,'slippage'=>0.1],
        ['from'=>'A','to'=>'Ex','rate'=>0.6,'capacity'=>9,'slippage'=>0],
    ],'Ex',5)];
    return Inertia::render('Terminal', ['statistics'=>$statistics,'research'=>$research,'alerts' => app(NotificationPreview::class)->forDemo(), 'intelligence' => DB::table('intelligence')->where('league', 'Demo')->orderByDesc('published_at')->get(), 'series' => $quotes->groupBy('item'), 'signals' => $signals, 'evaluations' => DB::table('evaluations')->whereIn('signal_id', $signals->pluck('id'))->get(), 'clock' => DemoReplay::END, 'account' => DB::table('accounts')->where('league', 'Demo')->first(), 'trades' => DB::table('trades')->whereIn('signal_id', $signals->pluck('id'))->orderBy('id')->get()]);
});
Route::post('/signals/{id}/{action}', function (int $id, string $action) {
    return DB::transaction(function () use ($id, $action) {
        $account = DB::table('accounts')->where('league', 'Demo')->lockForUpdate()->first();
        $positions = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where(['league' => 'Demo', 'source' => 'fixture']);
        $reserved = (clone $positions)->where('status', 'Queued')->sum('price');
        $invested = DB::table('trades')->join('signals', 'signals.id', '=', 'trades.signal_id')->where(['status' => 'Executed', 'side' => 'buy'])->sum('amount');
        $signal = (clone $positions)->where('signals.id', $id)->select('signals.*', 'quotes.price')->firstOrFail();
        if ($action === 'queue') {
            abort_if($signal->price > $account->max_entry || $reserved + $signal->price > $account->cash || $reserved + $invested + $signal->price > $account->max_committed, 422, 'Capital limit reached.');
        }
        $status = ['queue' => 'Queued', 'dismiss' => 'Dismissed', 'release' => 'Available'][$action] ?? abort(404);
        $prior = $action === 'release' ? 'Queued' : 'Available';
        $allowed = DB::table('quotes')->where(['source' => 'fixture', 'league' => 'Demo'])->select('id');
        abort_unless(DB::table('signals')->whereIn('quote_id', $allowed)->where(['id' => $id, 'status' => $prior])->where('review_at', '>', DemoReplay::END)->update(['status' => $status]), 409);

        return back();
    });
})->whereNumber('id');

Route::post('/preferences', function (Request $request) {
    $settings = $request->validate(['max_entry' => 'required|numeric|min:0|max:1000000', 'max_committed' => 'required|numeric|min:0|max:1000000', 'level' => 'required|integer|between:1,100']);
    DB::table('accounts')->where('league', 'Demo')->update($settings);

    return back();
});
Route::post('/record/{id}', function (Request $request, int $id) {
    $data = $request->validate(['amount' => 'required|numeric|decimal:0,4|min:0.0001|max:1000000', 'side' => 'required|in:buy,sell']);

    return DB::transaction(function () use ($id, $data) {
        $account = DB::table('accounts')->where('league', 'Demo')->lockForUpdate()->first();
        $buy = $data['side'] === 'buy';
        $signal = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where(['signals.id' => $id, 'league' => 'Demo', 'source' => 'fixture', 'status' => $buy ? 'Queued' : 'Executed'])->select('signals.id', 'quotes.price')->first();
        abort_unless($signal, 409);
        abort_if($buy && ($data['amount'] > $signal->price || $data['amount'] > $account->cash), 422, 'Fill exceeds reserved entry.');
        DB::table('trades')->insert($data + ['signal_id' => $id, 'recorded_at' => now()]);
        DB::table('accounts')->where('id', $account->id)->increment('cash', ($buy ? -1 : 1) * $data['amount']);
        DB::table('signals')->where('id', $id)->update(['status' => $buy ? 'Executed' : 'Closed']);

        return back();
    });
})->whereNumber('id');
