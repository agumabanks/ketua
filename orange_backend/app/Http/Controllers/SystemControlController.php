<?php
namespace App\Http\Controllers;
use App\Services\SystemControl;
use Illuminate\Http\Request;
final class SystemControlController extends Controller {
 private function authorizeControl(Request $request):void {abort_unless(\App\Services\AdminMfa::verified($request),403,'Fresh administrator MFA is required for system controls.');}
 public function show(Request $request){$this->authorizeControl($request);return response()->json(['status'=>true,'controls'=>SystemControl::all(),'definitions'=>SystemControl::DEFINITIONS,'health'=>SystemControl::snapshot(),'recent_audit'=>\Illuminate\Support\Facades\Schema::hasTable('admin_activity_logs') ? \Illuminate\Support\Facades\DB::table('admin_activity_logs')->orderByDesc('id')->limit(30)->get(['id','admin_user','action','target_type','target_id','description','ip_address','created_at']) : []]);}
 public function update(Request $request){$this->authorizeControl($request);$data=$request->validate(['key'=>'required|string|in:maintenance_mode,read_only_mode,new_registrations_enabled,new_topups_enabled,discovery_replay_enabled,support_banner','value'=>'present','reason'=>'required|string|min:5|max:255','confirmed'=>'accepted']);$value=SystemControl::set($data['key'],$data['value'],(int)$request->session()->get('admin_id'),$data['reason']);if ($request->expectsJson()) return response()->json(['status'=>true,'key'=>$data['key'],'value'=>$value]); return back()->with('success',ucfirst(str_replace('_',' ',$data['key'])).' updated.')->with('control_value',$value);}
}
