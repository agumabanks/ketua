<?php
namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Support\Str;

class EventCoverController extends Controller
{
    private function record(string $kind,string $id)
    {
        abort_unless(in_array($kind,['live','event'],true),404);
        return DB::table($kind==='live'?'live_rooms':'experiences')->find($id);
    }

    public function upload(Request $request)
    {
        $v=$request->validate(['kind'=>'required|in:live,event','id'=>'required|string|max:40','cover'=>'required|image|mimes:jpeg,jpg,png,webp|max:6144|dimensions:max_width=4096,max_height=4096']);
        $row=$this->record($v['kind'],$v['id']);
        abort_unless($row&&(int)($v['kind']==='live'?$row->host_id:$row->owner_id)===(int)auth('app_users')->id(),403);
        $file=$request->file('cover');$size=getimagesize($file->getRealPath());abort_unless($size&&$size[0]*$size[1]<=12000000,422,'Choose an image up to 12 megapixels.');
        $source=imagecreatefromstring(file_get_contents($file->getRealPath()));abort_unless($source,422,'Choose a valid cover photo.');
        $scale=min(1,1920/max($size[0],$size[1]));$image=imagecreatetruecolor(max(1,(int)($size[0]*$scale)),max(1,(int)($size[1]*$scale)));
        imagecopyresampled($image,$source,0,0,0,0,imagesx($image),imagesy($image),$size[0],$size[1]);ob_start();imagejpeg($image,null,86);$bytes=ob_get_clean();imagedestroy($image);imagedestroy($source);
        $path='private/event-covers/'.Str::uuid().'.jpg';Storage::disk('local')->put($path,$bytes);
        try{DB::transaction(function()use($v,$path){
            $table=$v['kind']==='live'?'live_rooms':'experiences';$current=DB::table($table)->where('id',$v['id'])->lockForUpdate()->first();
            abort_unless($current&&(int)($v['kind']==='live'?$current->host_id:$current->owner_id)===(int)auth('app_users')->id(),403);
            $updates=['cover_path'=>$path,'cover_status'=>'pending','updated_at'=>now()];
            // Replacing cover art does not publish it before review, even for an already-approved event.
            DB::table($table)->where('id',$v['id'])->update($updates);
        });}catch(\Throwable $e){Storage::disk('local')->delete($path);throw $e;}
        return response()->json(['status'=>true,'message'=>'Cover submitted for review. It appears after approval.']);
    }

    private function visible($row,string $kind,int $viewer):bool
    {
        if(!$row)return false;
        $owner=(int)($kind==='live'?$row->host_id:$row->owner_id);
        if($owner===$viewer)return true;
        if($kind==='event'&&!$owner)return $row->published&&$row->review_status==='approved'&&!$row->private;
        $u=DB::table('users')->find($owner);$me=DB::table('users')->find($viewer);
        if(!$u||!$me||$u->is_block||$me->is_block||(bool)$u->qa_coin_mode!==(bool)$me->qa_coin_mode)return false;
        if(in_array((string)$viewer,explode(',',(string)$u->blocked_users),true)||in_array((string)$owner,explode(',',(string)$me->blocked_users),true))return false;
        if($kind==='live')return $row->status==='open'&&$row->ends_at>now()&&(!$row->private||($row->experience_id&&(int)DB::table('experiences')->where('id',$row->experience_id)->value('amount_minor')>0));
        return $row->published&&$row->review_status==='approved'&&(!$row->private||(int)$row->amount_minor>0);
    }

    public function show(string $kind,string $id)
    {
        $row=$this->record($kind,$id);abort_unless($this->visible($row,$kind,(int)auth('app_users')->id())&&$row->cover_status==='approved',404);
        return $this->file($row);
    }
    public function preview(string $kind,string $id){return $this->file($this->record($kind,$id));}
    private function file($row)
    {
        abort_unless($row&&$row->cover_path&&str_starts_with($row->cover_path,'private/event-covers/')&&Storage::disk('local')->exists($row->cover_path),404);
        return response()->file(Storage::disk('local')->path($row->cover_path),['Content-Type'=>'image/jpeg','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function review(Request $request)
    {
        $v=$request->validate(['kind'=>'required|in:live,event','id'=>'required|string|max:40','status'=>'required|in:approved,rejected','revision'=>'required|string|size:64']);
        DB::transaction(function()use($v){
            $table=$v['kind']==='live'?'live_rooms':'experiences';
            $row=DB::table($table)->where('id',$v['id'])->lockForUpdate()->first();abort_unless($row&&$row->cover_path,404);
            abort_unless(hash_equals(hash('sha256',$row->cover_path),$v['revision']),409,'This cover changed. Preview the new cover before reviewing it.');
            DB::table($table)->where('id',$v['id'])->update(['cover_status'=>$v['status'],'updated_at'=>now()]);
            if($v['kind']==='event')DB::table('live_rooms')->where('experience_id',$v['id'])->where('cover_path',$row->cover_path)->update(['cover_status'=>$v['status'],'updated_at'=>now()]);
            AdminActivityLog::record('cover.'.$v['status'],$v['kind'],$v['id'],'Reviewed event cover for publication.');
        });
        return back()->with('success','Cover review saved.');
    }
}
