<?php

namespace App\Economy;

use Illuminate\Support\Facades\DB;

final class NotificationPreview
{
    public function forDemo(): array
    {
        return DB::table('signals')->join('quotes', 'quote_id', '=', 'quotes.id')->where(['source' => 'fixture', 'league' => 'Demo', 'status' => 'Available'])->select('signals.id', 'item', 'price', 'review_at', 'target')->get()->map(fn ($s) => [
            'id' => $s->id, 'title' => $s->item, 'reason' => 'Discount versus the preceding 24 hours with elevated fixture turnover.',
            'capital' => (float) $s->price, 'profit' => null, 'risk' => 'Historical averages may fail to recover.', 'expires' => $s->review_at,
        ])->all();
    }

    public function observed(bool $proactive = false): array
    {
        $markets=DB::table('quotes')->where('source','ggg-hourly')->where('observed_at','>=',now()->subHours(2))->distinct()->get(['league','source','denomination']);
        $labels=app(MarketNames::class)->all();
        $result=[];
        foreach($markets as $market) {
            $wallet=DB::table('accounts')->where('league',PositionBook::accountKey($market))->first();
            if (!$wallet) continue;
            $summary=app(WalletSummary::class)->forMarket($market,$wallet);
            foreach(app(MarketBrief::class)->candidates($market,$summary) as $s) {
                if (!$s['affordable'] || $s['origin'] !== 'observed') continue;
                $review = ResearchReview::latest($s['id']);
                $result[]=['id'=>$s['id'],'suppression_key'=>implode('|',[$market->league,$market->source,$market->denomination,$s['item'],$s['strategy']]),
                    'strategy'=>$s['strategy'], 'title'=>$labels[$s['item']]??$s['item'],'reason'=>$s['strategy'].' in the delayed GGG exchange digest.',
                    'capital'=>$s['price'],'units_traded'=>$s['volume'],'unit'=>$labels[$market->denomination]??$market->denomination,'league'=>$market->league,'profit'=>null,
                    'risk'=>$review ? 'Research check: '.$review->verification.' Guide role: '.$review->role.'. '.($review->url ?? '') : 'Manual bid, ask and size verification required.','expires'=>$s['expiry'],
                    'verification'=>TelegramDesk::links($s['id'],(object)['source'=>$market->source,'observed_at'=>$s['at']]), 'url'=>url('/opportunities/'.$s['id'])];
            }
        }
        return app(RecommendationPreferences::class)->rank($result, 'poe2', $proactive);
    }
}
