<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class ResearchReview
{
    private const CHECKS = [
        'bid' => 'Check what a buyer will pay for your full stack.',
        'spread' => 'Compare the current buy and sell prices after gold costs.',
        'baseline' => 'Compare the historical average with the typical price before assuming a rebound.',
        'guide' => 'Verify the guide still recommends this exact item variant.',
    ];

    public function packets(): array
    {
        $market = (object) ['league' => config('market.league'), 'source' => 'ggg-hourly', 'denomination' => config('market.reference')];
        $labels = app(MarketNames::class)->all();
        $packets = [];
        foreach (app(MarketBrief::class)->candidates($market, null, 20) as $s) {
            if ($s['origin'] !== 'observed') {
                continue;
            }
            $sources = DB::table('content_observations as o')->join('quotes as q', 'q.id', '=', 'o.quote_id')
                ->join('source_content as c', 'c.id', '=', 'o.content_id')
                ->where(['q.league' => $market->league, 'q.item' => $s['item'], 'q.source' => $market->source, 'q.denomination' => $market->denomination])
                ->whereBetween('c.published_at', [now()->subHours(48), now()])->orderByDesc('o.analysed_at')->orderByDesc('o.id')
                ->limit(12)->get(['c.id', 'c.title', 'c.url', 'o.excerpt'])->unique('id')->values()->all();
            $passages = DB::table('source_passages as p')->join('source_content as c', 'c.id', '=', 'p.content_id')
                ->where(fn ($q) => $q->where('p.section', '!=', 'transcript')->orWhereIn('p.content_id', DB::table('video_transcripts')->where('remote_allowed', true)->select('content_id')))
                ->where(['p.league' => $market->league, 'p.item' => $s['item']])->whereBetween('c.published_at', [now()->subHours(48), now()])
                ->orderByDesc('c.published_at')->orderBy('c.id')->orderBy('p.section')->limit(12)
                ->get(['c.id', 'c.title', 'c.url', 'p.section', 'p.excerpt', 'p.role']);
            $sources = array_merge($sources, $passages->all());
            $hour = \Carbon\CarbonImmutable::parse($s['at'], 'UTC');
            $previous = DB::table('quotes')->where((array) $market)->where('item', $s['item'])
                ->whereBetween('observed_at', [$hour->subDay(), $hour->subHour()])->pluck('price');
            $packet = ['signal' => $s['id'], 'league' => $market->league, 'item' => $s['item'], 'name' => $labels[$s['item']] ?? $s['item'],
                'denomination' => $market->denomination, 'observation' => $s['at'], 'expiry' => $s['expiry'],
                'prior_hours' => $previous->count(), 'prior_median' => $previous->median(), 'price' => $s['price'], 'historical_reference' => $s['target'], 'volume' => $s['volume'], 'sources' => $sources];
            $ticket = hash('sha256', json_encode($packet, JSON_THROW_ON_ERROR));
            $packets[$ticket] = $packet;
        }
        return $packets;
    }

    public function pending(): array
    {
        $packets = $this->packets();
        $done = DB::table('research_reviews')->whereIn('ticket', array_keys($packets))->pluck('ticket')->all();
        return array_diff_key($packets, array_flip($done));
    }

    public function record(array $input): void
    {
        $ticket = $input['ticket'] ?? null;
        $packet = is_string($ticket) ? ($this->packets()[$ticket] ?? null) : null;
        $role = $input['role'] ?? null;
        $check = $input['check'] ?? null;
        $source = $input['content_id'] ?? null;
        if (! $packet || ! is_string($check) || ! isset(self::CHECKS[$check]) ||
            ! in_array($role, ['required', 'optional', 'replaced', 'advised against', 'unclear'], true) ||
            ($source === null ? $role !== 'unclear' : ! in_array($source, array_column($packet['sources'], 'id'), true)) ||
            ($source === null && $check === 'guide')) {
            throw new InvalidArgumentException('Review needs a current ticket, a supported check and evidence for its classification.');
        }
        $verification = self::CHECKS[$check];
        if ($packet['prior_hours'] > 0) {
            $verification .= sprintf(' Prior 24h median %.4g across %d observed hours.', $packet['prior_median'], $packet['prior_hours']);
        }
        DB::table('research_reviews')->insertOrIgnore(['ticket' => $ticket, 'signal_id' => $packet['signal'], 'role' => $role,
            'content_id' => $source, 'verification' => $verification, 'reviewed_at' => now('UTC')]);
    }

    public static function latest(int $signal): ?object
    {
        return DB::table('research_reviews as r')->leftJoin('source_content as c', 'c.id', '=', 'r.content_id')
            ->where('r.signal_id', $signal)->latest('r.id')->first(['r.role', 'r.verification', 'r.reviewed_at', 'c.url']);
    }
}
