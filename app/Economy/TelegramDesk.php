<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class TelegramDesk
{
    public function command(string $text): string
    {
        if (config('market.telegram_bug_reports_enabled') && ($answer = app(TelegramBugReportIntake::class)->followUp($text)) !== null) {
            return $answer;
        }
        if (($answer = app(StashReview::class)->reply($text)) !== null) {
            return $answer;
        }
        if (($answer = app(GearDecision::class)->reply($text)) !== null) {
            return $answer;
        }
        if (($answer = app(FilterDelivery::class)->poe2($text)) !== null) {
            return $answer;
        }
        if (($answer = app(TownCompanion::class)->reply($text)) !== null) {
            return $answer;
        }
        if (($answer = app(PobComparison::class)->reply($text)) !== null) {
            return $answer;
        }
        if (preg_match('/^\/vendor(?:\s+([\s\S]*))?$/D', trim($text), $match)) {
            return app(VendorCheck::class)->review($match[1] ?? '');
        }
        if (($preference = app(RecommendationPreferences::class)->command($text)) !== null) {
            return $preference;
        }
        if (($play = app(Poe1PlaySession::class)->command($text)) !== null) {
            return $play;
        }
        if (str_starts_with(ltrim($text), 'Item Class:')) {
            return app(VendorCheck::class)->review($text);
        }
        if (preg_match('/^anything (?:in my (?:bag|inventory) )?i shouldn[’\x27]t vendor[?.!]?$/iuD', trim($text))) {
            return VendorCheck::PROMPT;
        }

        if (($build = app(BuildCompanion::class)->command($text)) !== null) {
            return $build;
        }

        $parts = preg_split('/\s+/', trim($text));
        $cmd = array_shift($parts);
        if ($cmd === '/brief') {
            $settings = DB::table('session_briefs')->where('league', config('market.league'))->first();
            $lines = $settings ? app(SessionBrief::class)->lines($settings, false) : collect(app(NotificationPreview::class)->observed())->map(fn ($a) => $a['title'].' · '.$a['capital'].' '.$a['unit'].' · /check '.$a['id'])->take(4)->all();

            $lines = array_merge(app(TelegramAlerts::class)->guideChanges((string) config('market.league'), true, true), $lines);
            return $lines ? implode("\n\n", $lines) : 'No fresh leads meet your configured budget and evidence limits.';
        }
        if (in_array($cmd, ['/stash', '/listing', '/stash_sold'], true)) {
            $holdings = DB::table('stash_lots as l')->join('quotes as q', 'q.id', '=', 'l.quote_id')->where('remaining', '>', 0)->where('q.source', '!=', 'fixture');
            $names = app(MarketNames::class)->all();
            if ($cmd === '/stash') {
                return $holdings->orderByDesc('l.id')->limit(15)->get(['l.id', 'q.item', 'remaining', 'league'])->map(fn ($l) => 'Lot '.$l->id.' · '.$l->league.' · '.$l->remaining.' × '.($names[$l->item] ?? $l->item))->implode("\n") ?: 'No observed stash holdings recorded.';
            }
            if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1]) || (int) $parts[1] < 1 || ! preg_match('/^\d{1,7}(?:\.\d{1,4})?$/D', $parts[2]) || (float) $parts[2] <= 0) {
                return $cmd === '/listing' ? 'Use /listing LOT QUANTITY PRICE_PER_UNIT after checking comparable offers.' : 'Use /stash_sold LOT QUANTITY TOTAL_NET_PROCEEDS after the sale.';
            }
            $lot = $holdings->where('l.id', (int) $parts[0])->first(['l.id', 'remaining', 'unit_cost', 'item', 'denomination', 'source', 'league']);
            if (! $lot || (int) $parts[1] > $lot->remaining) {
                return 'Lot unavailable or requested quantity exceeds your recorded holding.';
            }
            if ($cmd === '/stash_sold') {
                if ((float) $parts[2] > 1000000) {
                    return 'Total net proceeds exceed the ledger limit.';
                }
                try {
                    app(StashSales::class)->record((int) $lot->id, ['quantity' => (int) $parts[1], 'proceeds' => $parts[2], 'receipt' => (string) Str::uuid()]);
                } catch (ValidationException $e) {
                    return collect($e->errors())->flatten()->first();
                }

                return 'Recorded completed sale · '.$parts[1].' units · total net proceeds '.$parts[2].' '.($names[$lot->denomination] ?? $lot->denomination).'.';
            }
            $mark = DB::table('quotes')->where(['source' => $lot->source, 'league' => $lot->league, 'denomination' => $lot->denomination, 'item' => $lot->item])->latest('observed_at')->first();
            $unit = $names[$lot->denomination] ?? $lot->denomination;
            $gross = round((int) $parts[1] * (float) $parts[2], 4);

            return implode("\n", ['Manual listing draft · '.$lot->league, 'Lot '.$lot->id.' · '.$parts[1].' × '.($names[$lot->item] ?? $lot->item),
                'Your asking price: '.$parts[2].' '.$unit.' each. Gross if all sell: '.$gross.' '.$unit.'.',
                'Latest reference: '.$mark->price.' '.$unit.' at '.$mark->observed_at.' UTC.',
                $lot->unit_cost === null ? 'Acquisition cost unknown.' : 'Recorded acquisition cost: '.$lot->unit_cost.' '.$unit.' each.',
                'Check the exact variant, stack price versus per-unit price and fees. Enter the listing manually in the appropriate in-game trade interface.',
                'https://www.pathofexile.com/trade2', url('/stash')]);
        }
        if ($cmd === '/queue') {
            $rows = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->where('source', '!=', 'fixture')
                ->whereIn('status', ['Queued', 'Executed'])->orderBy('review_at')->limit(15)->get(['signals.id', 'item', 'status']);
            $names = app(MarketNames::class)->all();

            return $rows->map(fn ($r) => $r->status.' · '.($names[$r->item] ?? $r->item).' · /check '.$r->id)->implode("\n") ?: 'No reserved entries or open positions.';
        }
        if (! in_array($cmd, ['/check', '/queue_item', '/dismiss', '/release', '/bought', '/sold'], true)) {
            if (!str_starts_with($text, '/') && DB::table('companion_play_sessions')->where(['owner' => 'telegram', 'game' => 'poe1'])->exists()) {
                return 'I’m unsure what you mean. Are you choosing a build, asking about boss fights or gear, or updating your character?';
            }
            return "/vendor ITEM TEXT · quick pre-vendor check\n/brief · current leads\n/stash · owned lots\n/listing LOT QUANTITY PRICE_PER_UNIT · manual listing draft\n/stash_sold LOT QUANTITY TOTAL_NET_PROCEEDS · record completed stash sale\n/queue · reservations and open positions\n/check ID · prices, evidence and manual listing checklist\n/queue_item ID · reserve capital\n/dismiss ID or /release ID\nAfter a completed one-unit trade, record its actual cost or net proceeds with /bought ID AMOUNT or /sold ID AMOUNT.";
        }
        if (! preg_match('/^[1-9][0-9]{0,17}$/D', $parts[0] ?? '')) {
            return 'Supply the numeric opportunity ID shown in the alert.';
        }
        $id = (int) $parts[0];
        $q = DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->where('signals.id', $id)
            ->first(['signals.id', 'status', 'target', 'review_at', 'item', 'league', 'source', 'denomination', 'price', 'observed_at', 'strategy']);
        if (! $q) {
            return 'Unknown opportunity ID.';
        }
        $names = app(MarketNames::class)->all();
        $unit = $names[$q->denomination] ?? $q->denomination;
        if ($cmd === '/check') {
            $scope = ['league' => $q->league, 'source' => $q->source, 'denomination' => $q->denomination, 'item' => $q->item];
            $latest = DB::table('quotes')->where($scope)->latest('observed_at')->first();
            $buy = DB::table('trades')->where(['signal_id' => $id, 'side' => 'buy'])->value('amount');
            $lines = [($names[$q->item] ?? $q->item).' · '.$q->league.' · '.$q->status, $q->strategy,
                "One-unit entry ceiling: $q->price $unit. Historical comparison: $q->target $unit.",
                "Latest reference: $latest->price $unit at $latest->observed_at UTC. Review by $q->review_at UTC."];
            if ($q->source === 'fixture') {
                $lines[] = 'Synthetic demonstration.';
            }
            if ($buy !== null) {
                $lines[] = "Recorded cost: $buy $unit. Ask for enough to cover cost and your required margin after expenses.";
            }
            $lines[] = 'In game: verify the item or variant, quantity, currency, current competing asks, buyer demand and gold. Set the listing price yourself. Record proceeds only after the sale.';
            $lines[] = self::links($id, $q);

            return implode("\n", $lines);
        }
        $action = ['/queue_item' => 'queue', '/release' => 'release', '/dismiss' => 'dismiss', '/bought' => 'buy', '/sold' => 'sell'][$cmd];
        $fill = in_array($action, ['buy', 'sell'], true);
        if (count($parts) !== ($fill ? 2 : 1) || ($fill && (! preg_match('/^\d{1,7}(?:\.\d{1,4})?$/D', $parts[1]) || (float) $parts[1] <= 0 || (float) $parts[1] > 1000000))) {
            return $fill ? "Use $cmd $id AMOUNT with the confirmed one-unit amount in $unit." : "Use $cmd $id.";
        }
        try {
            app(PositionBook::class)->change($id, $action, $fill ? (float) $parts[1] : null);
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->first() ?? 'Check your market settings.';
        } catch (HttpExceptionInterface $e) {
            return $e->getMessage() ?: 'Action unavailable. Recheck status, expiry, entry ceiling and wallet limits.';
        }

        return 'Opportunity #'.$id.' · '.DB::table('signals')->where('id', $id)->value('status').($fill ? ' · recorded '.$parts[1].' '.$unit : '');
    }

    public static function links(int $id, object $q): string
    {
        $links = [];
        if ($q->source === 'ggg-hourly') {
            $links[] = 'GGG hourly digest: '.ExchangeHistory::URL.'/'.(strtotime($q->observed_at.' UTC') - 3600);
        }
        foreach (DB::table('signal_evidence')->where('signal_id', $id)->pluck('url')->merge(DB::table('content_observations')->join('source_content', 'content_id', '=', 'source_content.id')->where('signal_id', $id)->pluck('url'))->unique()->take(4) as $url) {
            if (str_starts_with($url, 'https://')) {
                $links[] = 'Source: '.$url;
            }
        }
        if ($q->source !== 'fixture') {
            $links[] = 'Official trade site: https://www.pathofexile.com/trade2';
        }
        $links[] = 'Full evidence: '.($q->source === 'fixture' ? url('/demo?signal='.$id) : url('/opportunities/'.$id));

        return implode("\n", $links);
    }
}
