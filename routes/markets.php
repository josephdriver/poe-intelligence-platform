<?php

use App\Economy\MarketNames;
use App\Http\Middleware\OwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::middleware(OwnerAccess::class)->group(function () {
    Route::get('/markets', function (Request $request) {
        $filters = $request->validate(['search' => 'nullable|string|max:120', 'league' => 'nullable|string|max:255', 'watched' => 'sometimes|boolean', 'page' => 'sometimes|integer|min:1']);
        $markets = DB::table('quotes')->where('source', '!=', 'fixture');
        $leagues = (clone $markets)->distinct()->orderBy('league')->pluck('league');
        $league = $filters['league'] ?? config('market.league');
        if (! $leagues->contains($league)) {
            $league = $leagues->first();
        }
        $fields = ['league', 'source', 'denomination', 'item'];
        $latest = $markets->where('league', $league)->groupBy($fields)->select($fields)->selectRaw('MAX(observed_at) as observed_at');
        $rows = DB::table('quotes as q')->joinSub($latest, 'latest', function ($join) use ($fields) {
            foreach ([...$fields, 'observed_at'] as $field) {
                $join->on('q.'.$field, '=', 'latest.'.$field);
            }
        })->get(['q.*']);
        $tracked = DB::table('market_watchlist')->pluck('identity')->flip();
        $labels = app(MarketNames::class)->all();
        $results = $rows->map(function ($row) use ($labels, $tracked) {
            $row->name = $labels[$row->item] ?? $row->item;
            $row->unit = $labels[$row->denomination] ?? $row->denomination;
            $row->watched = $tracked->has(MarketNames::seriesKey($row));

            return $row;
        })->filter(fn ($row) => (! $request->boolean('watched') || $row->watched)
            && str_contains(mb_strtolower($row->name.' '.$row->item), mb_strtolower($filters['search'] ?? '')))
            ->sortBy([['watched', 'desc'], ['name', 'asc'], ['source', 'asc']])->values();
        $page = (int) ($filters['page'] ?? 1);
        $items = new LengthAwarePaginator($results->forPage($page, 30), $results->count(), 30, $page, ['path' => url('/markets'), 'query' => $request->query()]);

        return view('markets', compact('league', 'leagues', 'items', 'filters'));
    });

    Route::post('/markets/{quote}/watch', function (Request $request, int $quote) {
        $request->validate(['watch' => 'required|boolean']);
        $q = DB::table('quotes')->where('id', $quote)->where('source', '!=', 'fixture')->firstOrFail();
        $identity = MarketNames::seriesKey($q);
        if ($request->boolean('watch')) {
            DB::table('market_watchlist')->insertOrIgnore(['identity' => $identity, 'quote_id' => $q->id]);
        } else {
            DB::table('market_watchlist')->where('identity', $identity)->delete();
        }

        return back();
    })->whereNumber('quote');
});
