<?php

use App\Economy\ResearchReview;
use App\Economy\TelegramBugReportIntake;
use App\Economy\TelegramDesk;
use App\Economy\TelegramVendorPhoto;
use App\Http\Middleware\ResearchAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::post('/telegram/callback', function (Request $request) {
    $secret = config('market.telegram_secret');
    $owner = (string) config('market.telegram_chat');
    abort_unless($secret && $owner && hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
    if ($request->has('message')) {
        $msg = $request->input('message');
        abort_unless(($msg['chat']['type'] ?? null) === 'private' && (string) ($msg['chat']['id'] ?? '') === $owner && (string) ($msg['from']['id'] ?? '') === $owner, 403);
        $update = $request->input('update_id');
        abort_unless(is_int($update) && $update >= 0, 422);
        $photoCheck = app(TelegramVendorPhoto::class);
        if ($photoCheck->accepts($msg)) {
            // Reserve the receipt before fetching or decoding the photo; no media is stored.
            if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => 'message:'.$update, 'received_at' => now()])) {
                return response()->noContent();
            }

            return response()->json([
                'method' => 'sendMessage', 'chat_id' => $owner,
                'text' => $photoCheck->review($msg['photo']),
            ]);
        }
        if (config('market.telegram_bug_reports_enabled') && isset($msg['photo'])) {
            $reference = app(TelegramBugReportIntake::class)->capture($msg, $owner);

            return $reference === null ? response()->noContent() : response()->json([
                'method' => 'sendMessage', 'chat_id' => $owner,
                'text' => "Bug report {$reference} opened. Screenshot metadata only; no repair started.",
            ]);
        }
        if (isset($msg['document']) && ($msg['caption'] ?? '') === '/pob' && !isset($msg['forward_origin'])) {
            if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => 'message:'.$update, 'received_at' => now()])) {
                return response()->noContent();
            }
            return response()->json(['method' => 'sendMessage', 'chat_id' => $owner,
                'text' => app(\App\Economy\PobComparison::class)->document($msg['document'])]);
        }
        if (! is_string($msg['text'] ?? null)) {
            return response()->noContent();
        }

        if (preg_match('/^(?:send (?:me )?(?:my |the )?filter file|\/filter file)[.!]?$/iD', trim($msg['text']))) {
            if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => 'message:'.$update, 'received_at' => now()])) {
                return response()->noContent();
            }
            return response()->json(['method' => 'sendMessage', 'chat_id' => $owner, 'text' => app(\App\Economy\FilterDelivery::class)->file($owner)]);
        }
        return DB::transaction(function () use ($update, $msg, $owner) {
            if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => 'message:'.$update, 'received_at' => now()])) {
                return response()->noContent();
            }
            $input = $msg['text'];
            $reply = $msg['reply_to_message'] ?? [];
            $botId = explode(':', (string) config('market.telegram_token'))[0];
            if (strtolower(trim($input, " .!?")) === 'skip this' && $botId !== '' && (string) ($reply['from']['id'] ?? '') === $botId
                && preg_match('~(?:^|\s)/check (\d+)\b~', $reply['text'] ?? '', $card)) {
                $input = 'skip candidate '.$card[1];
            }
            $text = app(TelegramDesk::class)->command($input);

            return response()->json(['method' => 'sendMessage', 'chat_id' => $owner, 'text' => mb_substr($text, 0, 4096), 'link_preview_options' => ['is_disabled' => true]]);
        });
    }
    $event = $request->input('callback_query', []);
    abort_unless(($event['message']['chat']['type'] ?? null) === 'private' && (string) ($event['from']['id'] ?? '') === $owner && (string) ($event['message']['chat']['id'] ?? '') === $owner, 403);
    abort_unless(preg_match('/^(queue|dismiss):([1-9][0-9]*)$/D', $event['data'] ?? '', $m), 422);
    $receipt = $event['id'] ?? null;
    abort_unless(is_string($receipt) && strlen($receipt) > 0 && strlen($receipt) <= 128, 422);

    return DB::transaction(function () use ($receipt, $m) {
        if (! DB::table('callback_receipts')->insertOrIgnore(['receipt' => $receipt, 'received_at' => now()])) {
            return response()->noContent();
        }
        $command = $m[1] === 'queue' ? '/queue_item' : '/dismiss';
        $answer = app(TelegramDesk::class)->command($command.' '.$m[2]);

        return response()->json(['method' => 'answerCallbackQuery', 'callback_query_id' => $receipt, 'text' => mb_substr($answer, 0, 200)]);
    });
})->middleware('throttle:30,1');

Route::middleware(['throttle:30,1', ResearchAccess::class])->prefix('research')->group(function () {
    Route::get('/inbox', fn (ResearchReview $review) => response()->json((object) $review->pending()));
    Route::post('/reviews', function (Request $request, ResearchReview $review) {
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 8192, 413);
        try {
            $review->record($request->json()->all());
        } catch (InvalidArgumentException $error) {
            abort(422, $error->getMessage());
        }

        return response()->noContent();
    });
});
