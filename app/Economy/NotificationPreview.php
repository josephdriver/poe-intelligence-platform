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
}
