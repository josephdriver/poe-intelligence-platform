<?php

namespace App\Economy;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PositionBook
{
    public static function accountKey(object $quote): string
    {
        return $quote->source === 'fixture' ? 'Demo' : 'market:'.hash('sha256', json_encode([$quote->league, $quote->source, $quote->denomination]));
    }

    public static function adjustCash(string $wallet, float $delta): void
    {
        DB::update('UPDATE accounts SET cash = ROUND(cash + CAST(? AS DECIMAL(16,4)), 4) WHERE league = ?', [$delta, $wallet]);
    }

    public function change(int $id, string $action, ?float $amount = null): void
    {
        DB::transaction(function () use ($id, $action, $amount) {
            $market = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where('signals.id', $id)->select('league', 'source', 'denomination')->firstOrFail();
            $accountKey = self::accountKey($market);
            $account = DB::table('accounts')->where('league', $accountKey)->lockForUpdate()->first();
            if (! $account && $action !== 'dismiss') {
                throw ValidationException::withMessages(['capital' => 'Configure capital for this market first.']);
            }
            $positions = DB::table('signals')->join('quotes', 'quotes.id', '=', 'signals.quote_id')->where((array) $market);
            $s = (clone $positions)->where('signals.id', $id)->select('signals.*', 'quotes.price', 'quotes.item', 'quotes.observed_at')->lockForUpdate()->firstOrFail();
            $clock = $market->source === 'fixture' ? CarbonImmutable::parse(DemoReplay::END) : now()->toImmutable();
            $prior = match ($action) {
                'queue','dismiss' => ['Available', 'Under validation'],'release','buy' => ['Queued'],'sell' => ['Executed'],default => abort(404)
            };
            abort_unless(in_array($s->status, $prior, true), 409);
            if ($action !== 'sell' && $action !== 'release') {
                abort_if($clock->gte($s->review_at), 409, 'Review period expired.');
            }
            if ($action === 'queue' && $market->source !== 'fixture') {
                $latest = DB::table('quotes')->where((array) $market)->where('item', $s->item)->orderByDesc('observed_at')->first();
                abort_if(! $latest || $clock->subHours(2)->gt($latest->observed_at) || $latest->price > $s->price, 409, 'Latest price no longer supports entry.');
            }
            $reserved = (clone $positions)->where('status', 'Queued')->sum('price');
            if ($action === 'queue') {
                $invested = (clone $positions)->join('trades', 'signals.id', '=', 'trades.signal_id')->where(['side' => 'buy', 'status' => 'Executed'])->sum('amount');
                abort_if($s->price > min($account->max_entry, $account->cash * $account->position_percent / 100) || $reserved + $s->price > $account->cash || $reserved + $invested + $s->price > $account->max_committed, 422, 'Capital limit reached.');
                abort_if((clone $positions)->where('item', $s->item)->whereIn('status', ['Queued', 'Executed'])->exists(), 409, 'Existing position in this item.');
            }
            if (in_array($action, ['buy', 'sell'], true)) {
                abort_unless($amount !== null && $amount > 0, 422);
                abort_if($action === 'buy' && ($amount > $s->price || $amount > $account->cash), 422);
                DB::table('trades')->insert(['signal_id' => $id, 'side' => $action, 'amount' => $amount, 'recorded_at' => now()]);
                self::adjustCash($accountKey, $action === 'buy' ? -$amount : $amount);
            }
            $next = ['queue' => 'Queued', 'dismiss' => 'Dismissed', 'release' => $clock->gte($s->review_at) ? 'Expired' : 'Available', 'buy' => 'Executed', 'sell' => 'Closed'];
            DB::table('signals')->where('id',$id)->update(['status' => $next[$action]]);
        });
    }
}
