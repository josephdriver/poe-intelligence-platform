<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class CatalystAnalysis
{
    public function extract(string $text, array $names): array
    {
        $matched = array_values(array_filter($names, fn ($name) => mb_stripos($text, $name) !== false));
        if (! $matched) {
            return [];
        }
        $inferred = app(EvidenceModel::class)->extract($text, $matched, $this->validate(...));
        if ($inferred !== null) {
            return $inferred;
        }
        $rows = [];
        foreach ($matched as $name) {
            $start = mb_stripos($text, $name);
            $rows[] = ['item' => $name, 'excerpt' => mb_substr($text, $start, 200)];
        }

        return $rows;
    }

    public function validate(array $output, array $allowed, string $text): array
    {
        $rows = $output['mentions'] ?? null;
        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 25) {
            throw new UnexpectedValueException('Invalid mentions.');
        }
        foreach ($rows as $r) {
            if (! is_array($r) || count($r) !== 2 || ! in_array($r['item'] ?? null, $allowed, true) || ! is_string($r['excerpt'] ?? null) || strlen($r['excerpt']) > 1200 || ! str_contains($text, $r['excerpt']) || stripos($r['excerpt'], $r['item']) === false) {
                throw new UnexpectedValueException('Unsupported evidence.');
            }
        }

        return $rows;
    }

    public function process(object $content, string $league, string $source, CarbonImmutable $asOf): int
    {
        $published = CarbonImmutable::parse($content->published_at);
        $discovered = CarbonImmutable::parse($content->discovered_at);
        if ($asOf->lt($published) || $asOf->lt($discovered) || $asOf->diffInHours($published, true) > 48) {
            return 0;
        }
        $markets = DB::table('quotes')->where(compact('league', 'source'))->whereBetween('observed_at', [$asOf->subHours(2), $asOf])->orderByDesc('observed_at')->get()->unique('item')->keyBy('item');
        $labels = app(MarketNames::class)->all();
        $names = [];
        foreach ($markets as $id => $row) {
            $label = $labels[$id] ?? $id;
            $names[$label] = $id;
        }
        $matches = $this->extract($content->title."\n".$content->body, array_keys($names));
        $count = 0;
        foreach ($matches as $m) {
            $q = $markets[$names[$m['item']]];
            $candidate = DB::table('signals')->where('quote_id', $q->id)->where('strategy', 'Discount with turnover')->where('review_at', '>', $asOf)->first();
            $observation = isset($content->id) && $source !== 'fixture'
                ? ['content_id' => $content->id, 'quote_id' => $q->id, 'excerpt' => $m['excerpt'], 'analysed_at' => $asOf]
                : null;
            if (! $candidate) {
                if ($observation) {
                    DB::table('content_observations')->insertOrIgnore($observation);
                }

                continue;
            }
            $count += DB::transaction(function () use ($candidate, $q, $m, $content, $asOf, $observation) {
                $identity = ['quote_id' => $q->id, 'strategy' => 'Corroborated item mention', 'version' => '1'];
                $inserted = DB::table('signals')->insertOrIgnore($identity + ['origin' => $q->source === 'fixture' ? 'retrospective' : 'observed', 'detected_at' => $asOf, 'target' => $candidate->target, 'status' => 'Available', 'review_at' => $candidate->review_at]);
                $signalId = DB::table('signals')->where($identity)->value('id');
                if ($observation) {
                    DB::table('content_observations')->upsert([$observation + ['signal_id' => $signalId]], ['content_id', 'quote_id'], ['signal_id']);
                }
                DB::table('signal_evidence')->insertOrIgnore(['signal_id' => $signalId, 'url' => $content->url, 'reason' => $m['excerpt'], 'risk' => 'A mention and a price dislocation do not establish demand. Verify current bids and source context.']);

                return $inserted;
            });
        }

        return $count;
    }
}
