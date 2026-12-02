<?php
use App\Economy\DemoReplay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $quotes = DB::table('quotes')->where(['league'=>'Demo','source'=>'fixture'])->orderBy('observed_at')->get();
    $signals = DB::table('signals')->join('quotes','quotes.id','=','signals.quote_id')->where(['league'=>'Demo','source'=>'fixture'])->select('quotes.*','signals.id','signals.target','signals.status','signals.review_at','signals.strategy','signals.version')->orderByDesc('observed_at')->get()->sortByDesc(fn($s)=>$s->target/$s->price)->values();
    return Inertia::render('Terminal',['series'=>$quotes->groupBy('item'),'signals'=>$signals,'evaluations'=>DB::table('evaluations')->whereIn('signal_id',$signals->pluck('id'))->get(),'clock'=>DemoReplay::END]);
});
Route::post('/signals/{id}/{action}', function(int $id,string $action) {
    $status = ['queue'=>'Queued','dismiss'=>'Dismissed','release'=>'Available'][$action] ?? abort(404);
    $prior = $action === 'release' ? 'Queued' : 'Available';
    $allowed = DB::table('quotes')->where(['source'=>'fixture','league'=>'Demo'])->select('id');
    abort_unless(DB::table('signals')->whereIn('quote_id',$allowed)->where(['id'=>$id,'status'=>$prior])->where('review_at','>',DemoReplay::END)->update(['status'=>$status]),409);
    return back();
})->whereNumber('id');
