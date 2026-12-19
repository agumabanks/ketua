<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};
return new class extends Migration {
    public function up():void {
        Schema::table('creator_sales',fn(Blueprint $t)=>$t->string('service_category',30)->default('creator'));
        DB::table('creator_sales as s')->join('commerce_orders as o','o.id','=','s.order_id')->whereIn('s.source_kind',['ticket','reservation'])->select('s.id','o.snapshot')->orderBy('s.id')->chunk(100,function($rows){foreach($rows as $row){$data=json_decode($row->snapshot,true);if(!empty($data['service_category']))DB::table('creator_sales')->where('id',$row->id)->update(['service_category'=>$data['service_category']]);}});
    }
    public function down():void { /* Preserve settlement classification. */ }
};
