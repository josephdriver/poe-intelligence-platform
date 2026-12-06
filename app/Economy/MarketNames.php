<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

final class MarketNames
{
    public const REVISION = '5b1fd93cb70fa032c8ad8643bf7cd9b8d55d55c1';

    public const URL = 'https://raw.githubusercontent.com/PathOfBuildingCommunity/PathOfBuilding-PoE2/'.self::REVISION.'/src/Data/CurrencyNames.lua';

    public static function seriesKey(object $row): string
    {
        return hash('sha256', json_encode([$row->league, $row->source, $row->denomination, $row->item], JSON_THROW_ON_ERROR));
    }

    public function import(): int
    {
        $text = Http::timeout(25)->get(self::URL)->throw()->body();
        if (hash('sha256', $text) !== 'e79896f1a6bb7c132036742ccbab35d42b00b31e2f8f97136014856fe5b2a8a6') {
            throw new UnexpectedValueException('Item name source changed.');
        }
        preg_match_all('~^\s*\["(Metadata/Items/[^"\r\n]+)"\] = "([^"\r\n]+)",?\s*$~m', $text, $matches, PREG_SET_ORDER);
        if (! $matches) {
            throw new UnexpectedValueException('No market names found.');
        }
        $names = [];
        foreach ($matches as $match) {
            $names[$match[1]] = ['item' => $match[1], 'name' => $match[2], 'revision' => self::REVISION];
        }
        DB::transaction(function () use ($names) {
            foreach (array_chunk($names, 200) as $batch) {
                DB::table('market_names')->upsert($batch, ['item'], ['name', 'revision']);
            }
        });

        return count($names);
    }

    /** Each readable name must resolve to a single item across current observed markets. */
    public function guideCatalog(string $league): array
    {
        $labels = $this->all() + DB::table('guide_item_names')->pluck('name', 'item')->all();
        $items = DB::table('quotes')->where('league', $league)->whereIn('source', ['ninja-unique', 'ggg-hourly'])->distinct()->pluck('item');
        $byName = [];
        foreach ($items as $item) {
            $name = $labels[$item] ?? $item;
            $byName[mb_strtolower($name)][$item] = $name;
        }
        $catalog = [];
        foreach ($byName as $variants) {
            if (count($variants) === 1) {
                $catalog += $variants;
            }
        }

        return $catalog;
    }

    public function all(): array
    {
        return config('market.aliases') + DB::table('market_names')->pluck('name', 'item')->all();
    }
}
