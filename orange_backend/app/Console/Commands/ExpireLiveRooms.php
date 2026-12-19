<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\{LiveMedia,LiveAccess};
class ExpireLiveRooms extends Command {
 protected $signature='live:expire';
 protected $description='Close expired live sessions and enforce current admission for connected viewers.';
 public function handle(LiveMedia $media):int {
  if(!$media->configured())return 0;
  foreach(DB::table('live_rooms')->where('status','open')->orWhere(fn($q)=>$q->whereIn('status',['ended','banned','needs_price'])->where('updated_at','>',now()->subMinutes(10)))->limit(100)->get() as $r){
   try {
    if($r->ends_at<=now()||in_array($r->status,['ended','banned','needs_price'],true)){
     if(!in_array($r->status,['banned','needs_price'],true))DB::table('live_rooms')->where('id',$r->id)->update(['status'=>'ended']);
     $media->call('DeleteRoom',['room'=>$r->id]);continue;
    }
    $participants=$media->call('ListParticipants',['room'=>$r->id]);
    foreach($participants['participants']??[] as $p){
     if(!preg_match('/^user-(\d+)$/',$p['identity'],$m))continue;
     try{LiveAccess::room($r->id,(int)$m[1]);}catch(\DomainException $e){$media->call('RemoveParticipant',['room'=>$r->id,'identity'=>$p['identity']]);}
    }
   } catch(\Throwable $e){report($e);}
  }return 0;
 }
}
