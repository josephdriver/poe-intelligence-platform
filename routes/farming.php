<?php

use App\Economy\MarketNames;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/farming', function (Request $request) {
        $markets = DB::table('quotes')->where('source', 'ggg-hourly')->distinct()->orderBy('league')->get(['league', 'denomination']);
        $market = $markets->first(fn ($m) => $m->league === $request->query('league') && $m->denomination === $request->query('denomination')) ?? $markets->first(fn ($m) => $m->league === config('market.league')) ?? $markets->first();
        $profile = $market ? DB::table('play_profiles')->where((array) $market)->first() : null;
        $accessible = $profile ? json_decode($profile->accessible_content, true, flags: JSON_THROW_ON_ERROR) : [];
        $runs = collect();
        $options = collect();
        if ($profile) {
            $query = DB::table('farm_runs')->where('profile_id', $profile->id);
            $runs = (clone $query)->orderByDesc('recorded_at')->limit(20)->get();
            // Include losses and long runs in the rate, even if a past run exceeded today's time budget.
            $options = (clone $query)->where('build', $profile->build)->where('level', '<=', $profile->level)->whereIn('content', $accessible)
                ->where('recorded_at', '>=', now()->subDays(30))->groupBy('content')->select('content')
                ->selectRaw('COUNT(*) AS samples, AVG(minutes) AS mean_minutes, MAX(cost) AS max_cost, 60.0*SUM(receipts-cost)/SUM(minutes) AS rate')
                ->havingRaw('COUNT(*) >= 3 AND AVG(minutes) <= ?', [$profile->play_minutes])->orderByDesc('rate')->get();
        }

        return view('farming', compact('markets', 'market', 'profile', 'accessible', 'runs', 'options') + ['labels' => app(MarketNames::class)->all()]);
    });
    Route::post('/farming/profile', function (Request $request) {
        $scope = $request->validate(['league' => 'required|string|max:255', 'denomination' => 'required|string|max:255']);
        abort_unless(DB::table('quotes')->where($scope)->where('source', 'ggg-hourly')->exists(), 404);
        $p = $request->validate(['level' => 'required|integer|between:1,100', 'build' => 'required|string|max:100', 'play_minutes' => 'required|integer|between:1,1440', 'accessible_content' => 'required|string|max:1024']);
        $content = array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/', $p['accessible_content'])))));
        if (! $content || max(array_map('mb_strlen', $content)) > 100) {
            throw ValidationException::withMessages(['accessible_content' => 'Enter an activity on each line, up to 100 characters each.']);
        }
        $p['accessible_content'] = json_encode($content, JSON_THROW_ON_ERROR);
        DB::table('play_profiles')->upsert([$scope + $p], ['league', 'denomination'], array_keys($p));

        return redirect('/farming?'.http_build_query($scope));
    });
    Route::post('/farming/runs/{id}', function (Request $request, int $id) {
        $profile = DB::table('play_profiles')->where('id', $id)->firstOrFail();
        $run = $request->validate(['receipt' => 'required|uuid', 'content' => 'required|string|max:100', 'minutes' => 'required|integer|between:1,1440', 'receipts' => 'required|numeric|decimal:0,4|min:0|max:1000000', 'cost' => 'required|numeric|decimal:0,4|min:0|max:1000000']);
        if (! in_array($run['content'], json_decode($profile->accessible_content, true), true)) {
            throw ValidationException::withMessages(['content' => 'Select an accessible activity.']);
        }
        DB::table('farm_runs')->insertOrIgnore($run + ['profile_id' => $id, 'level' => $profile->level, 'build' => $profile->build, 'recorded_at' => now()]);

        return redirect('/farming?'.http_build_query(['league' => $profile->league, 'denomination' => $profile->denomination]));
    })->whereNumber('id');
});
