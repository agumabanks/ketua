<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
 public function up():void {
  Schema::create('earner_approval_rules',function(Blueprint $t){$t->string('category',30)->primary();$t->boolean('enabled')->default(false);$t->unsignedInteger('delay_minutes')->default(60);$t->unsignedInteger('generation')->default(1);$t->string('updated_by')->nullable();$t->timestamps();});
  foreach(array_keys(\App\Services\EarnerAccess::CATEGORIES) as $category)DB::table('earner_approval_rules')->insert(['category'=>$category,'enabled'=>false,'delay_minutes'=>60,'generation'=>1,'created_at'=>now(),'updated_at'=>now()]);
  Schema::table('earner_services',function(Blueprint $t){$t->timestamp('applied_at')->nullable();$t->timestamp('auto_approve_at')->nullable()->index();$t->unsignedInteger('auto_generation')->nullable();$t->unsignedInteger('application_version')->default(1);$t->unsignedInteger('review_version')->default(0);$t->string('review_source',20)->nullable();});
  Schema::table('user_notification',fn(Blueprint $t)=>$t->string('action',30)->nullable());
  Schema::create('earner_service_events',function(Blueprint $t){$t->id();$t->unsignedBigInteger('service_id')->index();$t->unsignedBigInteger('user_id')->index();$t->string('category',30);$t->string('from_status',20)->nullable();$t->string('to_status',20);$t->string('source',20);$t->string('actor')->nullable();$t->text('note')->nullable();$t->timestamp('created_at');});
  Schema::create('earner_approval_deliveries',function(Blueprint $t){$t->id();$t->unsignedBigInteger('service_id');$t->unsignedInteger('review_version');$t->unsignedBigInteger('user_id')->index();$t->unsignedBigInteger('notification_id');$t->string('category',30);$t->string('status',20);$t->unsignedInteger('attempts')->default(0);$t->timestamp('next_attempt_at')->nullable();$t->timestamp('claimed_until')->nullable();$t->timestamp('delivered_at')->nullable();$t->timestamps();$t->unique(['service_id','review_version']);});
 }
 public function down():void {
  Schema::dropIfExists('earner_approval_deliveries');Schema::dropIfExists('earner_service_events');Schema::dropIfExists('earner_approval_rules');
  Schema::table('user_notification',fn(Blueprint $t)=>$t->dropColumn('action'));
  Schema::table('earner_services',fn(Blueprint $t)=>$t->dropColumn(['applied_at','auto_approve_at','auto_generation','application_version','review_version','review_source']));
 }
};
