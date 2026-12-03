<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class CatalystAnalysis
{
    public function extract(string $text, array $names): array
    {
        return $this->extractEvidence($text, $names)['mentions'];
    }

    private function extractEvidence(string $text, array $names): array
    {
        $names = array_values(array_filter($names, fn ($name) => $name !== '' && mb_stripos($text, $name) !== false));
        $rows = [];
        if ($names) {
            // Prefer the full variant at a given position. A separate base mention can still match later.
            usort($names, fn ($a, $b) => strlen($b) <=> strlen($a));
            $canonical = array_combine(array_map('mb_strtolower', $names), $names);
            $alternatives = implode('|', array_map(fn ($name) => preg_quote($name, '~'), $names));
            preg_match_all('~(?<![\pL\pN_])(?:'.$alternatives.')(?![\pL\pN_])~iu', $text, $hits, PREG_OFFSET_CAPTURE);
            foreach ($hits[0] as [$hit, $offset]) {
                $name = $canonical[mb_strtolower($hit)] ?? null;
                if ($name !== null && ! isset($rows[$name])) {
                    $start = mb_strlen(substr($text, 0, $offset));
                    $rows[$name] = ['item' => $name, 'excerpt' => mb_substr($text, max(0, $start - 80), 200 + mb_strlen($hit))];
                }
            }
        }
        if ($rows) {
            $inferred = app(EvidenceModel::class)->extract($text, array_column($rows, 'item'), $this->validate(...));
            if ($inferred !== null) {
                return ['mentions' => $inferred, 'extractor' => 'AI-assisted extraction'];
            }
        }
        return ['mentions' => array_values($rows), 'extractor' => 'Item-name match'];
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
        $evidence = $this->extractEvidence($content->title."\n".$content->body, array_keys($names));
        $count = 0;
        foreach ($evidence['mentions'] as $m) {
            $q = $markets[$names[$m['item']]];
            $candidate = DB::table('signals')->where('quote_id', $q->id)->where('strategy', 'Discount with turnover')->where('review_at', '>', $asOf)->first();
            $observation = isset($content->id) && $source !== 'fixture'
                ? ['content_id' => $content->id, 'quote_id' => $q->id, 'excerpt' => $m['excerpt'], 'extractor' => $evidence['extractor'], 'analysed_at' => $asOf]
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
