<?php
namespace App\Http\Controllers;

use App\Models\{Users,Conversation,Message};
use App\Services\{ProfileVisibility,UserAlerts};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class LiveEventRequestController extends Controller
{
    public function create(Request $request)
    {
        $v=$request->validate(['recipient_id'=>'required|integer|min:1','client_key'=>'required|uuid','topic'=>'required|string|max:120','note'=>'nullable|string|max:240']);
        $me=(int)auth('app_users')->id();abort_if($me===(int)$v['recipient_id'],422,'Choose someone else to request a live.');
        return DB::transaction(function()use($v,$me){
            $ids=[$me,(int)$v['recipient_id']];sort($ids);$users=Users::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');$sender=$users->get($me);$recipient=$users->get($v['recipient_id']);
            abort_unless($sender&&$recipient&&!$sender->is_block&&!$recipient->is_block&&(bool)$sender->qa_coin_mode===(bool)$recipient->qa_coin_mode,403,'This request is unavailable.');
            foreach([$sender,$recipient] as $person)abort_unless($person->dob&&\Carbon\Carbon::parse($person->dob)->age>=18,403,'Live requests are for adults.');
            abort_if(in_array($recipient->id,explode(',',(string)$sender->blocked_users))||in_array($sender->id,explode(',',(string)$recipient->blocked_users)),403,'Conversation unavailable.');
            $old=DB::table('live_event_requests')->where('sender_id',$me)->where('client_key',$v['client_key'])->first();
            if($old){abort_unless((int)$old->recipient_id===(int)$v['recipient_id']&&$old->topic===trim($v['topic'])&&($old->note??'')===trim($v['note']??''),409,'Request key already used.');return response()->json(['status'=>true,'data'=>$this->resource($old)]);}
            $cid=implode('_',$ids);$conversation=Conversation::where('conversation_id',$cid)->lockForUpdate()->first();
            abort_if($conversation&&($conversation->blocked_by_a||$conversation->blocked_by_b),403,'Conversation unavailable.');
            abort_unless($conversation||ProfileVisibility::allows($sender,$recipient),403,'Conversation unavailable.');
            abort_if(DB::table('live_event_requests')->where('sender_id',$me)->where('recipient_id',$recipient->id)->whereIn('status',['pending','accepted'])->exists(),409,'You already have an open live request with this person.');
            abort_if(DB::table('live_event_requests')->where('sender_id',$me)->where('created_at','>',now()->subDay())->count()>=10,429,'You have sent enough live requests for today.');
            $id=(string)Str::uuid();$row=['id'=>$id,'sender_id'=>$me,'recipient_id'=>$recipient->id,'client_key'=>$v['client_key'],'topic'=>trim($v['topic']),'note'=>trim($v['note']??'')?:null,'status'=>'pending','created_at'=>now(),'updated_at'=>now()];DB::table('live_event_requests')->insert($row);
            $conversation??=Conversation::create(['conversation_id'=>$cid,'user_a'=>$ids[0],'user_b'=>$ids[1]]);
            $body='Live request · '.trim($v['topic']);
            Message::create(['conversation_id'=>$cid,'sender_id'=>$me,'receiver_id'=>$recipient->id,'body'=>$body,'message_type'=>'live_request','live_request_id'=>$id,'client_key'=>$v['client_key']]);
            $conversation->last_message=$body;$conversation->last_message_by=$me;$conversation->last_message_at=now();$conversation->save();
            $muted=$conversation->user_a==$recipient->id?$conversation->muted_by_a:$conversation->muted_by_b;
            if(!$muted)DB::afterCommit(function()use($recipient,$sender){try{UserAlerts::send($recipient->id,'New live request',($sender->fullname?:'A member').' requested a live event.');}catch(\Throwable $e){\Illuminate\Support\Facades\Log::notice('Live request notification deferred.');}});
            return response()->json(['status'=>true,'data'=>$this->resource(DB::table('live_event_requests')->find($id))]);
        });
    }
    private function resource($row):array
    {
        return ['id'=>$row->id,'sender_id'=>(int)$row->sender_id,'recipient_id'=>(int)$row->recipient_id,'topic'=>$row->topic,'note'=>$row->note,'status'=>$row->status,'experience_id'=>$row->experience_id??null];
    }
    private function owned(string $id)
    {
        $row=DB::table('live_event_requests')->find($id);abort_unless($row&&in_array((int)auth('app_users')->id(),[(int)$row->sender_id,(int)$row->recipient_id],true),404);return $row;
    }
    public function show(string $id){return response()->json(['status'=>true,'data'=>$this->resource($this->owned($id)),'can_host'=>\App\Services\EarnerAccess::approved((int)auth('app_users')->id(),'live_host')]);}
    public function state(Request $request)
    {
        $v=$request->validate(['id'=>'required|uuid','status'=>'required|in:accepted,declined']);
        return DB::transaction(function()use($v){
            $this->owned($v['id']);$row=DB::table('live_event_requests')->where('id',$v['id'])->lockForUpdate()->first();abort_unless((int)$row->recipient_id===(int)auth('app_users')->id(),403);
            if($row->status===$v['status'])return response()->json(['status'=>true]);
            abort_unless($row->status==='pending',409,'This live request has already been handled.');
            DB::table('live_event_requests')->where('id',$row->id)->update(['status'=>$v['status'],'updated_at'=>now()]);return response()->json(['status'=>true]);
        });
    }
}
