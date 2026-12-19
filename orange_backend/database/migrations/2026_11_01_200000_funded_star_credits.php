<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void {
        if (!Schema::hasTable('star_funding_lots')) Schema::create('star_funding_lots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('user_id')->index();$t->uuid('source_order');$t->string('currency_code',3);
            $t->unsignedInteger('stars_remaining');$t->unsignedBigInteger('value_remaining');$t->timestamps();$t->unique(['user_id','source_order']);
        });
        if (!Schema::hasTable('star_transactions')) Schema::create('star_transactions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('sender_id')->index();$t->unsignedBigInteger('receiver_id')->index();
            $t->uuid('client_key')->nullable();$t->string('funding_type',20);$t->uuid('source_order')->nullable();
            $t->string('currency_code',3)->nullable();$t->unsignedBigInteger('gross_minor')->default(0);$t->timestamps();
            $t->unique(['sender_id','client_key']);
        });
        $giftColumn=collect(Schema::getColumns('gift_cash_earnings'))->firstWhere('name','gift_transaction_id');
        if(!$giftColumn['nullable']) Schema::table('gift_cash_earnings',fn(Blueprint $t)=>$t->unsignedBigInteger('gift_transaction_id')->nullable()->change());
        if (!Schema::hasColumn('gift_cash_earnings','star_transaction_id')) Schema::table('gift_cash_earnings',fn(Blueprint $t)=>$t->unsignedBigInteger('star_transaction_id')->nullable()->unique());
        // Preserve existing unused paid Stars. Previously delivered Stars are
        // not retroactively monetized; untraceable promotional units gain no funding.
        DB::table('premium_usage')->where('purchased_stars','>',0)->orderBy('user_id')->chunk(100,function($rows){
            foreach($rows as $row) DB::transaction(function()use($row){
                DB::table('users')->where('id',$row->user_id)->lockForUpdate()->first();
                $usage=DB::table('premium_usage')->where('user_id',$row->user_id)->lockForUpdate()->first();
                $orders=DB::table('commerce_orders')->where('user_id',$row->user_id)->where('kind','pack')->where('status','settled')->orderBy('created_at')->orderBy('id')->get()->filter(function($o){$s=json_decode($o->snapshot,true);return ($s['reward_type']??'star')==='star' && (int)($s['quantity']??0)>0;});
                $total=$orders->sum(fn($o)=>(int)json_decode($o->snapshot,true)['quantity']);
                $spent=max(0,$total-(int)$usage->purchased_stars);
                foreach($orders as $o){
                    $quantity=(int)json_decode($o->snapshot,true)['quantity'];$used=min($spent,$quantity);$spent-=$used;$left=$quantity-$used;
                    if($left>0) DB::table('star_funding_lots')->insertOrIgnore(['user_id'=>$row->user_id,'source_order'=>$o->id,'currency_code'=>$o->currency_code,'stars_remaining'=>$left,'value_remaining'=>intdiv($o->amount_minor*$left+$quantity-1,$quantity),'created_at'=>now(),'updated_at'=>now()]);
                }
            });
        });
    }
    public function down(): void { /* Preserve monetary receipts and outstanding funding. */ }
};
