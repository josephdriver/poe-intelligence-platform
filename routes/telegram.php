<?php

use App\Economy\PositionBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

Route::post('/telegram/callback', function (Request $request, PositionBook $decisions) {
    $secret = config('market.telegram_secret');
    $owner = (string) config('market.telegram_chat');
    abort_unless($secret && $owner && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
    $event = $request->input('callback_query', []);
    abort_unless(($event['message']['chat']['type'] ?? null) === 'private' && (string) ($event['from']['id'] ?? '') === $owner && (string) ($event['message']['chat']['id'] ?? '') === $owner, 403);
    abort_unless(preg_match('/^(queue|dismiss):([1-9][0-9]*)$/D', $event['data'] ?? '', $m), 422);
    $receipt = $event['id'] ?? null;
    abort_unless(is_string($receipt) && strlen($receipt) > 0 && strlen($receipt) <= 128, 422);

    return DB::transaction(function () use ($receipt, $decisions, $m) {
        if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => $receipt, 'received_at' => now()])) {
            return response()->noContent();
        }
        try {
            $decisions->change((int) $m[2], $m[1]);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 409) {
                throw $e;
            }
        }

        return response()->noContent();
    });
})->middleware('throttle:30,1');
