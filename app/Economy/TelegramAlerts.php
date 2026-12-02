<?php
namespace App\Economy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class TelegramAlerts
{
    public function send(array $alert): string
    {
        $token=config('market.telegram_token');
        $chat=config('market.telegram_chat');
        if (!$token || !$chat) return 'preview';
        $hour=now('UTC')->hour;
        $start=config('market.quiet_start'); $end=config('market.quiet_end');
        if ($start!==null && $end!==null && ($start<=$end ? $hour>=$start && $hour<$end : $hour>=$start || $hour<$end)) return 'quiet hours';
        $key="telegram:".hash('sha256',$chat.':'.$alert['id']);
        if (!Cache::add($key,true,now()->addDay())) return 'suppressed';
        // Keep the reservation on an ambiguous delivery timeout to avoid duplicates.
        $unit=$alert['unit']??'Ex';
        $scope=$alert['league']??'Synthetic replay';
        $message=$scope." · ".$alert['title']."\n".$alert['reason']."\nCapital: ".$alert['capital']." ".$unit." · Net profit unknown\n".$alert['risk']."\nReview by ".$alert['expires']." UTC\n".($alert['url']??url('/?signal='.$alert['id']));
        try { $response=Http::timeout(10)->post("https://api.telegram.org/bot$token/sendMessage",['chat_id'=>$chat,'text'=>$message,'reply_markup'=>['inline_keyboard'=>[[['text'=>'Queue','callback_data'=>'queue:'.$alert['id']],['text'=>'Dismiss','callback_data'=>'dismiss:'.$alert['id']]]]]]);
        } catch(\Illuminate\Http\Client\ConnectionException) { throw new RuntimeException('Telegram transport unavailable.'); }
        if (!$response->successful() || $response->json('ok')!==true) throw new RuntimeException('Telegram delivery failed.');
        return 'sent';
    }
}
