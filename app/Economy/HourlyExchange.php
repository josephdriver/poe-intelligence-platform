<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class HourlyExchange
{
    public static function edges(string $league, string $hour, array $items = []): array
    {
        $query = DB::table('exchange_pairs')->where(['league' => $league, 'observed_at' => $hour]);
        if ($items) {
            $query->whereIn('base', $items)->whereIn('quote', $items);
        }
        $edges = [];
        foreach ($query->get() as $p) {
            $edges[$p->base][$p->quote] = [$p->base_units, $p->quote_units];
            $edges[$p->quote][$p->base] = [$p->quote_units, $p->base_units];
        }
        return $edges;
    }

    public static function received(int $units, ?array $edge): ?int
    {
        if (! $edge || $units > $edge[0]) {
            return null;
        }

        return (int) floor($units * $edge[1] / $edge[0]);
    }
}
