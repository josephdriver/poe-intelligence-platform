<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SessionBrief
{
    public function due(object $settings, CarbonImmutable $now): bool
    {
        $local = $now->setTimezone($settings->timezone);

        return $local->hour === (int) $settings->hour && in_array((string) $local->dayOfWeekIso, explode(',', $settings->days), true);
    }

    public function lines(object $settings, bool $proactive = true): array
    {
        $labels = app(MarketNames::class)->all();
        $unit = $labels[$settings->denomination] ?? $settings->denomination;
        $rows = [];
        $research = app(BuildResearch::class)->candidates($settings->league);
        foreach ($research as $r) {
            if (! $r['sell_review']) {
                continue;
            }
            $rows[] = sprintf('Review an owned holding: %s · %d units recorded · %+.1f%% price change. Check bids before selling any units you need for your build. %s', $labels[$r['item']] ?? $r['item'], $r['held'], $r['change'], url('/drops/'.$r['mark']->id));
            $rows[array_key_last($rows)].="\nGuide: ".$r['refs']->first()->url;
            if (count($rows) >= 2) {
                break;
            }
        }
        foreach ($research as $r) {
            if ($r['held'] > 0) {
                continue;
            }
            if (! $r['eligible'] || $r['unit'] !== $settings->denomination || $r['mark']->price > $settings->entry_cap) {
                continue;
            }
            $market = (object) ['league' => $settings->league, 'source' => $r['mark']->source, 'denomination' => $r['unit']];
            $wallet = DB::table('accounts')->where('league', PositionBook::accountKey($market))->first();
            if ($wallet && $r['mark']->price > app(WalletSummary::class)->forMarket($market, $wallet)['entry_limit']) {
                continue;
            }
            $rows[] = sprintf('%s · %s · %.4g %s per unit. %d guide authors this week, %d last week. Price change %+.1f%%. Verify rolls, live ask and resale liquidity.', $labels[$r['item']] ?? $r['item'], $r['build'], $r['mark']->price, $unit, $r['authors'], $r['earlier'], $r['change']);
            $rows[array_key_last($rows)].="\n".implode("\n",$r['refs']->pluck('url')->unique()->take(2)->all())."\nTrade site: https://www.pathofexile.com/trade2";
            if (count($rows) >= 3) {
                break;
            }
        }
        foreach (app(NotificationPreview::class)->observed($proactive) as $alert) {
            if ($alert['league'] !== $settings->league || $alert['unit'] !== $unit || $alert['capital'] > $settings->entry_cap) {
                continue;
            }
            $rows[] = $alert['title'].' · '.$alert['capital'].' '.$unit.' · recheck before '.$alert['expires'].' UTC. /check '.$alert['id']."\n".($alert['verification']??$alert['url']);
            if (count($rows) >= 4) {
                break;
            }
        }

        return $rows;
    }
}
