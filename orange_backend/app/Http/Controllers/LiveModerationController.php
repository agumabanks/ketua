<?php
namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Services\LiveMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LiveModerationController extends Controller
{
    public function index(Request $request)
    {
        $v=$request->validate(['q'=>'nullable|string|max:120']);
        $rooms=DB::table('live_rooms as r')->join('users as u','u.id','=','r.host_id')
            ->select('r.*','u.fullname')->when($v['q']??null,fn($q,$s)=>$q->where(fn($q)=>$q->where('r.title','like','%'.$s.'%')->orWhere('u.fullname','like','%'.$s.'%')))
            ->orderByDesc('r.created_at')->paginate(30)->withQueryString();
        $people=DB::table('users')->where('is_fake',0)->when($v['q']??null,fn($q,$s)=>$q->where('fullname','like','%'.$s.'%'))->orderByDesc('discovery_banned')->orderByDesc('id')->limit(50)->get(['id','fullname','discovery_banned','is_block']);
        return view('live-moderation',compact('rooms','people'));
    }

    public function room(Request $request,LiveMedia $media)
    {
        $v=$request->validate(['id'=>'required|uuid|exists:live_rooms,id','banned'=>'required|boolean','note'=>'required|string|min:5|max:2000']);
        DB::transaction(function()use($v){
            $room=DB::table('live_rooms')->where('id',$v['id'])->lockForUpdate()->first();
            if(!$v['banned']&&$room->status!=='banned')return;
            abort_if(!$v['banned']&&$room->private&&(!$room->experience_id||(int)DB::table('experiences')->where('id',$room->experience_id)->value('amount_minor')<1),422,'Set a paid VIP ticket price before restoring this room.');
            DB::table('live_rooms')->where('id',$room->id)->update(['status'=>$v['banned']?'banned':($room->ends_at>now()?'open':'ended'),'host_seen_at'=>null,'moderation_note'=>$v['note'],'updated_at'=>now()]);
            AdminActivityLog::record('live.'.($v['banned']?'ban':'restore'),'live_room',$room->id,$v['note']);
        });
        if($v['banned'])$media->call('DeleteRoom',['room'=>$v['id']]);
        return back()->with('success',$v['banned']?'Stream banned and disconnected.':'Stream ban removed. The host can reconnect while the room is valid.');
    }

    public function discovery(Request $request)
    {
        $v=$request->validate(['user_id'=>'required|integer|exists:users,id','banned'=>'required|boolean','note'=>'required|string|min:5|max:2000']);
        DB::transaction(function()use($v){
            DB::table('users')->where('id',$v['user_id'])->lockForUpdate()->first();
            DB::table('users')->where('id',$v['user_id'])->update(['discovery_banned'=>$v['banned']]);
            AdminActivityLog::record('discovery.'.($v['banned']?'ban':'restore'),'user',$v['user_id'],$v['note']);
        });
        return back()->with('success','Swipe visibility updated. Existing conversations stay available.');
    }
}
