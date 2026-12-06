<?php

use App\Economy\BuildResearch;
use App\Economy\MarketNames;
use App\Economy\SessionBrief;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/build-watch', function (BuildResearch $research, SessionBrief $brief) {
        $league = (string) config('market.league');
        $items = DB::table('quotes')->where('league', $league)->whereIn('source', ['ggg-hourly', 'ninja-unique'])->groupBy('source', 'item', 'denomination')->selectRaw('MAX(id) AS id, source, item, denomination')->orderBy('item')->get();
        $settings = DB::table('session_briefs')->where('league', $league)->first();
        $leads = [];
        foreach (DB::table('source_content')->where('published_at', '>=', now()->subDays(14))->latest('published_at')->limit(100)->get() as $source) {
            if (str_starts_with($source->creator, 'guide-feed:')) {
                $leads[$source->url] = $source;
            }
            foreach ($research->links($source->body) as $url) {
                $leads[$url] = $source;
            }
        }
        $history = DB::table('build_predictions')->where('league', $league)->latest('detected_at')->limit(20)->get();

        $sources = DB::table('source_content')->where(fn ($q) => $q->where('creator', 'like', 'youtube:%')->orWhere('creator', 'like', 'guide-feed:%'))->latest('published_at')->limit(100)->get();
        $references = DB::table('guide_dependencies as g')->join('quotes as q', 'q.id', '=', 'g.quote_id')->where('g.league', $league)
            ->latest('g.published_at')->limit(100)->get(['g.*', 'q.item']);
        return view('build-watch', ['league' => $league, 'items' => $items, 'labels' => app(MarketNames::class)->all(), 'rows' => $research->candidates($league),
            'settings' => $settings, 'alerts' => $settings ? $brief->lines($settings) : [], 'leads' => $leads, 'history' => $history,
            'sources' => $sources, 'references' => $references,
            'passages' => DB::table('source_passages')->whereIn('content_id', $sources->pluck('id'))->where('league', $league)->get()->groupBy('content_id'),
            'transcripts' => DB::table('video_transcripts')->whereIn('content_id', $sources->pluck('id'))->pluck('permission', 'content_id')]);
    });
    Route::post('/build-watch/videos/{id}/transcript', function (Request $request, int $id) {
        $v = $request->validate(['body' => 'required|string|max:100000', 'permission' => 'required|in:creator-supplied,authorized', 'remote_allowed' => 'sometimes|accepted']);
        DB::transaction(function () use ($id, $v, $request) {
            abort_unless(DB::table('source_content')->where('id', $id)->where('creator', 'like', 'youtube:%')->lockForUpdate()->first(), 404);
            DB::table('video_transcripts')->updateOrInsert(['content_id' => $id], [
                'body' => $v['body'], 'permission' => $v['permission'], 'remote_allowed' => $request->boolean('remote_allowed'), 'imported_at' => now(),
            ]);
        });
        app(\App\Economy\SourcePassages::class)->refresh($id);
        return redirect('/build-watch');
    })->whereNumber('id');
    Route::post('/build-watch/guide', function (Request $request, BuildResearch $research) {
        $research->record($request->all());

        return redirect('/build-watch');
    });
    Route::post('/build-watch/session/remove', function () {
        DB::table('session_briefs')->where('league', config('market.league'))->delete();

        return redirect('/build-watch');
    });
    Route::post('/build-watch/session', function (Request $request) {
        $league = (string) config('market.league');
        $v = $request->validate(['days' => 'required|array|min:1|max:7', 'days.*' => 'required|integer|between:1,7|distinct', 'timezone' => 'required|timezone', 'hour' => 'required|integer|between:0,23', 'denomination' => 'required|string|max:255', 'entry_cap' => 'required|numeric|min:0|max:10000000']);
        abort_unless(DB::table('quotes')->where(['league' => $league, 'denomination' => $v['denomination']])->whereIn('source', ['ggg-hourly', 'ninja-unique'])->exists(), 422);
        $v['days'] = implode(',', $v['days']);
        DB::table('session_briefs')->updateOrInsert(compact('league'), $v);

        return redirect('/build-watch');
    });
});
