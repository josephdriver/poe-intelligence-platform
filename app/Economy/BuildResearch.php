<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BuildResearch
{
    /** Record the owner's attribution of a guide dependency to one exact observed market series. */
    public function record(array $input, bool $fromFeed = false): string
    {
        $v = Validator::make($input, [
            'quote_id' => 'required|integer', 'build' => 'required|string|max:120', 'creator' => 'required|string|max:120',
            'url' => 'required|url:https|max:1200', 'role' => ['required', Rule::in(['required', 'optional', 'upgrade', 'replaced', 'advised against', 'unknown'])],
            'evidence' => 'required|string|min:8|max:500', 'published_at' => 'required|date|before_or_equal:now',
        ])->validate();
        $q = DB::table('quotes')->where('id', $v['quote_id'])->whereIn('source', ['ggg-hourly', 'ninja-unique'])->first();
        if (! $q || $q->league !== config('market.league')) {
            throw ValidationException::withMessages(['quote_id' => 'Choose an exact item from the configured current league.']);
        }
        $url = preg_split('/[?#]/', $v['url'])[0];
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        if (parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PORT) !== null || ! in_array($host, ['maxroll.gg', 'www.icy-veins.com', 'icy-veins.com', 'mobalytics.gg'], true) || ! preg_match('~^/(?:poe-?2|path-of-exile-2)/.+~i', parse_url($url, PHP_URL_PATH) ?? '')) {
            throw ValidationException::withMessages(['url' => 'Use a PoE 2 guide URL from Maxroll, Icy Veins or Mobalytics.']);
        }
        $url = rtrim($url, '/');
        $id = hash('sha256', json_encode([$q->league, $url, $q->source, $q->item, $q->denomination]));
        // Importing the same reference again must not make an older recommendation look new.
        $record = [
            'identity' => $id, 'origin' => $fromFeed ? 'feed' : 'manual', 'league' => $q->league, 'url' => $url, 'publisher' => str_replace('www.', '', $host),
            'creator' => mb_strtolower(trim($v['creator'])), 'build' => mb_strtolower(trim($v['build'])),
            'role' => $v['role'], 'evidence' => $v['evidence'], 'quote_id' => $q->id,
            'published_at' => CarbonImmutable::parse($v['published_at'], 'UTC')->utc(), 'observed_at' => now('UTC'),
        ];
        DB::transaction(function () use ($record, $id, $q, $fromFeed) {
            $prior = DB::table('guide_dependencies')->where('identity', $id)->lockForUpdate()->first();
            if ($prior && (($fromFeed && $prior->origin === 'manual') || $record['published_at']->lt($prior->published_at))) {
                return;
            }
            DB::table('guide_dependencies')->upsert([$record], ['identity'], ['creator', 'build', 'role', 'evidence', 'published_at', 'origin', 'quote_id']);
            $name = app(MarketNames::class)->guideCatalog($q->league)[$q->item] ?? null;
            if ($name === null) {
                return;
            }
            $claim = GuideRoles::match($record['evidence'], $name);
            if (! $claim || $claim['role'] !== $record['role'] || $record['published_at']->lt(now()->subDays(14))) {
                return;
            }
            $transition = $prior && $prior->creator === $record['creator'] && $prior->build === $record['build'] && $prior->role !== $record['role'];
            if ($prior && $prior->creator === $record['creator'] && $prior->build === $record['build'] && $prior->role === $record['role']) {
                return;
            }
            if (! $transition && ! preg_match('/\b(now|replaces|replaced)\b/i', $claim['excerpt'])) {
                return;
            }
            $scope = ['q.item' => $q->item, 'q.league' => $q->league, 'q.source' => $q->source];
            $held = DB::table('stash_lots')->join('quotes as q', 'quote_id', '=', 'q.id')->where($scope)->where('remaining', '>', 0)->exists();
            $queued = DB::table('signals')->join('quotes as q', 'quote_id', '=', 'q.id')->where($scope)->where('status', 'Queued')->where('review_at', '>', now())->exists();
            if ($held || $queued) {
                $fields = collect($record)->only(['league', 'creator', 'build', 'role', 'published_at', 'url'])->all();
                $fields += ['item' => $name, 'excerpt' => $claim['excerpt']];
                DB::table('guide_changes')->insertOrIgnore($fields + ['fingerprint' => hash('sha256', json_encode([$fields, $q->item], JSON_THROW_ON_ERROR))]);
            }
        });

        return $id;
    }

    public function candidates(string $league): array
    {
        $clock = now('UTC')->toImmutable();
        $guides = DB::table('guide_dependencies as g')->join('quotes as q', 'g.quote_id', '=', 'q.id')
            ->where('g.league', $league)->where('role', 'required')->whereBetween('published_at', [$clock->subDays(14), $clock])
            ->where('g.observed_at', '<=', $clock)->orderByDesc('published_at')
            ->get(['g.*', 'q.item', 'q.source', 'q.denomination']);
        $rows = [];
        foreach ($guides->groupBy(fn ($g) => json_encode([$g->build, $g->item, $g->source, $g->denomination])) as $refs) {
            $g = $refs->first();
            $series = DB::table('quotes')->where(['league' => $league, 'item' => $g->item, 'source' => $g->source, 'denomination' => $g->denomination]);
            $mark = (clone $series)->where('observed_at', '<=', $clock)->latest('observed_at')->first();
            if (! $mark) {
                continue;
            }
            $at = CarbonImmutable::parse($mark->observed_at, 'UTC');
            $baseline = (clone $series)->whereBetween('observed_at', [$at->subHours(30), $at->subHours(18)])->orderByDesc('observed_at')->first();
            $change = $baseline && $baseline->price > 0 ? 100 * ($mark->price / $baseline->price - 1) : null;
            $recent = $refs->filter(fn ($r) => $r->published_at >= $clock->subDays(7)->toDateTimeString());
            $previous = $refs->diffKeys($recent);
            $authors = $recent->pluck('creator')->unique()->count();
            $breadth = $authors >= 2 && $recent->pluck('publisher')->unique()->count() >= 2;
            $growing = $breadth && $authors > $previous->pluck('creator')->unique()->count();
            $fresh = $at->gte($clock->subHours($g->source === 'ggg-hourly' ? 2 : 12));
            $active = $g->source === 'ggg-hourly' ? $mark->volume >= 120 : $mark->listing_count >= 5;
            $established = $breadth && $previous->pluck('creator')->unique()->count() >= 2 && $previous->pluck('publisher')->unique()->count() >= 2;
            $eligible = $fresh && $active && $change !== null && $change >= -15 && (($growing && $change <= 5) || ($established && $change <= -5));
            $scope = ['q.league' => $league, 'q.item' => $g->item, 'q.source' => $g->source, 'q.denomination' => $g->denomination];
            $held = (int) DB::table('stash_lots')->join('quotes as q', 'q.id', '=', 'quote_id')->where($scope)->sum('remaining');
            $held += DB::table('signals')->join('quotes as q', 'q.id', '=', 'quote_id')->where($scope)->where('status', 'Executed')->count();
            $sellReview = $held > 0 && $fresh && $active && $breadth && $change !== null && $change >= 10;
            $rows[] = ['build' => $g->build, 'item' => $g->item, 'unit' => $g->denomination, 'mark' => $mark, 'change' => $change,
                'held' => $held, 'sell_review' => $sellReview, 'established' => $established, 'eligible' => $eligible, 'authors' => $authors, 'earlier' => $previous->pluck('creator')->unique()->count(),
                'fresh' => $fresh, 'active' => $active, 'growing' => $growing, 'refs' => $refs];
        }

        return collect($rows)->sortBy([['eligible', 'desc'], ['authors', 'desc'], ['build', 'asc']])->values()->all();
    }

    public function evaluate(string $league): void
    {
        $clock = now('UTC')->toImmutable();
        foreach ($this->candidates($league) as $row) {
            if (! $row['eligible']) {
                continue;
            }
            $refs = $row['refs']->sortBy('identity')->map(fn ($r) => ['source' => $r->url, 'author' => $r->creator, 'evidence' => $r->evidence, 'published' => $r->published_at])->values()->all();
            $id = hash('sha256', json_encode([$league, $row['item'], $row['unit'], $row['mark']->source, $row['build'], $refs], JSON_THROW_ON_ERROR));
            DB::table('build_predictions')->insertOrIgnore(['identity' => $id, 'league' => $league, 'build' => $row['build'], 'item' => $row['item'],
                'quote_id' => $row['mark']->id, 'detected_at' => $clock, 'evidence' => json_encode($refs, JSON_THROW_ON_ERROR)]);
        }
        foreach ([24 => 'evaluated_at', 72 => 'evaluated_72h_at'] as $hours => $evaluationColumn) {
            DB::table('build_predictions')->where('league', $league)->whereNull($evaluationColumn)->where('detected_at', '<=', $clock->subHours($hours))->chunkById(100, function ($batch) use ($clock, $hours, $evaluationColumn) {
                foreach ($batch as $p) {
                    $base = DB::table('quotes')->where('id', $p->quote_id)->first();
                    $due = CarbonImmutable::parse($p->detected_at, 'UTC')->addHours($hours);
                    $end = $due->addHours($base->source === 'ggg-hourly' ? 2 : 6);
                    $q = DB::table('quotes')->where(['league' => $base->league, 'item' => $base->item, 'source' => $base->source, 'denomination' => $base->denomination])
                        ->whereBetween('observed_at', [$due, $end->min($clock)])->orderBy('observed_at')->first();
                    if ($q || $clock->gte($end)) {
                        DB::table('build_predictions')->where('id', $p->id)->update([$evaluationColumn => $clock, 'movement_'.$hours.'h' => $q ? 100 * ($q->price / $base->price - 1) : null]);
                    }
                }
            });
        }
    }

    /** Discover referenced pages without fetching or republishing publisher content. */
    public function links(string $body): array
    {
        preg_match_all('~https://(?:maxroll\.gg|(?:www\.)?icy-veins\.com|mobalytics\.gg)/(?:poe-?2|path-of-exile-2)/[a-zA-Z0-9/_-]+~i', $body, $matches);

        return array_values(array_unique($matches[0]));
    }
}
