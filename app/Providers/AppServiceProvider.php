<?php
namespace App\Providers;
use App\Economy\Operations;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider
{
    public function boot():void
    {
        $last=0;
        Queue::looping(static function() use(&$last){
            if (time()-$last>=60) {Operations::heartbeat('worker');$last=time();}
        });
    }
}
