<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
    public function up(): void {
        Schema::create('earner_services',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('user_id')->index();$t->string('category',30);$t->string('status',20)->default('pending');
            $t->text('plan');$t->text('reason');$t->text('review_note')->nullable();$t->timestamp('reviewed_at')->nullable();$t->timestamps();$t->unique(['user_id','category']);
        });
        // Preserve existing creator approvals and approved venue operators.
        DB::table('earner_accounts')->orderBy('user_id')->chunk(100,function($rows){foreach($rows as $row)DB::table('earner_services')->insertOrIgnore(['user_id'=>$row->user_id,'category'=>'creator','status'=>$row->status,'plan'=>$row->note??'Existing creator application','reason'=>'Migrated existing application; review the original plan.','review_note'=>$row->review_note??null,'created_at'=>$row->created_at??now(),'updated_at'=>now()]);});
        DB::table('place_listings')->whereNotNull('owner_id')->where('status','approved')->orderBy('id')->chunk(100,function($rows){foreach($rows as $row)DB::table('earner_services')->insertOrIgnore(['user_id'=>$row->owner_id,'category'=>['stay'=>'airstay','date'=>'date_venues','spa'=>'spa'][$row->category],'status'=>'approved','plan'=>'Existing approved listing #'.$row->id,'reason'=>'Preserve existing approved venue access.','created_at'=>now(),'updated_at'=>now()]);});
        Schema::table('experiences',function(Blueprint $t){$t->unsignedBigInteger('owner_id')->nullable()->index();$t->string('review_status',20)->default('approved');$t->text('review_note')->nullable();});
        Schema::table('place_reservations',function(Blueprint $t){$t->string('payment_status',20)->default('unpaid');$t->uuid('payment_order_id')->nullable()->unique();});
        Schema::table('experience_tickets',function(Blueprint $t){$t->timestamp('checked_in_at')->nullable();$t->uuid('payment_order_id')->nullable()->unique();});
        Schema::table('creator_sales',function(Blueprint $t){$t->string('source_kind',20)->default('content');$t->timestamp('service_ends_at')->nullable();});
        Schema::table('earning_policy',function(Blueprint $t){$t->unsignedInteger('host_creator_bps')->nullable();});
        Schema::table('users',function(Blueprint $t){$t->string('moderation_status',20)->default('active');$t->text('moderation_note')->nullable();});
        Schema::table('short_videos',fn(Blueprint $t)=>$t->boolean('admin_hidden')->default(false));
    }
    public function down(): void {
        // Financial and moderation history is intentionally retained on rollback.
    }
};
