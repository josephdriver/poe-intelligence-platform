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

    public function observed(): array
    {
        return DB::table('signals')->join('quotes', 'quotes.id', '=', 'quote_id')->where('source', 'ggg-hourly')->whereIn('status', ['Under validation', 'Available'])->where('review_at', '>', now())->orderByDesc('observed_at')->limit(25)->get(['signals.id', 'item', 'price', 'league', 'source', 'denomination', 'review_at', 'strategy'])->map(fn ($s) => [
            'id' => $s->id, 'title' => $s->item, 'reason' => $s->strategy.' in the delayed GGG exchange digest.', 'capital' => (float) $s->price, 'unit' => $s->denomination, 'league' => $s->league, 'profit' => null, 'risk' => 'Manual bid, ask and size verification required.', 'expires' => $s->review_at,
            'url' => url('/observatory').'?'.http_build_query(['league' => $s->league, 'source' => $s->source, 'denomination' => $s->denomination, 'item' => $s->item]),
        ])->all();
    }
}
