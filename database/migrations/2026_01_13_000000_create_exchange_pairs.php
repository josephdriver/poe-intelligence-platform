<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('exchange_pairs',function(Blueprint $t){
            $t->id();$t->string('league');$t->timestamp('observed_at');$t->string('base');$t->string('quote');$t->unsignedBigInteger('base_units');$t->unsignedBigInteger('quote_units');
            $t->unique(['league','observed_at','base','quote']);
        });
    }
    public function down():void {Schema::dropIfExists('exchange_pairs');}
};
