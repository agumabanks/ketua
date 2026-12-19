<?php
namespace App\Services;
use App\Models\AdminActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
final class SystemControl {
 public const DEFAULTS=['maintenance_mode'=>false,'read_only_mode'=>false,'new_registrations_enabled'=>true,'new_topups_enabled'=>true,'discovery_replay_enabled'=>false,'support_banner'=>''];
 public const DEFINITIONS=[
  'maintenance_mode'=>['type'=>'boolean','label'=>'Maintenance mode','default'=>false], 'read_only_mode'=>['type'=>'boolean','label'=>'Read-only mode','default'=>false],
  'new_registrations_enabled'=>['type'=>'boolean','label'=>'New registrations','default'=>true], 'new_topups_enabled'=>['type'=>'boolean','label'=>'New wallet top-ups','default'=>true],
  'discovery_replay_enabled'=>['type'=>'boolean','label'=>'Discovery replay','default'=>false], 'support_banner'=>['type'=>'string','label'=>'Support banner','default'=>''],
 ];
 public static function available():bool{return Schema::hasTable('system_controls');}
 public static function all():array { $values=[]; if(self::available()) foreach(DB::table('system_controls')->get() as $row)if(isset(self::DEFINITIONS[$row->control_key]))$values[$row->control_key]=self::cast($row->control_value,$row->value_type); foreach(self::DEFINITIONS as $key=>$def)if(!array_key_exists($key,$values))$values[$key]=$def['default']; return $values; }
 public static function get(string $key,mixed $fallback=null):mixed { if(!isset(self::DEFINITIONS[$key]))return $fallback; $fallback=$fallback??self::DEFINITIONS[$key]['default']; if(!self::available())return $fallback; $row=DB::table('system_controls')->where('control_key',$key)->first(); return $row?self::cast($row->control_value,$row->value_type):$fallback; }
 public static function enabled(string $key):bool{return (bool)self::get($key,false);}
 public static function set(string $key,mixed $value,int $adminId,string $reason):mixed {
  abort_unless(isset(self::DEFINITIONS[$key]),422,'Unknown system control.'); abort_unless(self::available(),503,'System controls are not installed.'); $def=self::DEFINITIONS[$key];
  if($def['type']==='boolean'){ $value=filter_var($value,FILTER_VALIDATE_BOOLEAN,FILTER_NULL_ON_FAILURE); abort_unless($value!==null,422,'Boolean control value required.'); }
  else {$value=trim((string)$value);abort_unless(mb_strlen($value)<=500,422,'Control value is too long.');}
  $encoded=$def['type']==='boolean'?($value?'true':'false'):$value; $before=null;
  DB::transaction(function()use($key,$encoded,$def,$adminId,$reason,&$before){$row=DB::table('system_controls')->where('control_key',$key)->lockForUpdate()->first();$before=$row?self::cast($row->control_value,$row->value_type):null;DB::table('system_controls')->updateOrInsert(['control_key'=>$key],['control_value'=>$encoded,'value_type'=>$def['type'],'description'=>$def['label'],'updated_by'=>$adminId,'updated_at'=>now(),'created_at'=>$row?->created_at??now()]);AdminActivityLog::record('system_control.update','system_control',$key,json_encode(['before'=>$before,'after'=>self::cast($encoded,$def['type']),'reason'=>$reason],JSON_THROW_ON_ERROR));});
  return $value;
 }
 public static function snapshot():array { $disk=@disk_total_space(base_path());$free=@disk_free_space(base_path());$database=true;$cacheReady=false;try{DB::select('select 1');}catch(\Throwable){$database=false;}try{$cacheReady=cache()->getStore()!==null;}catch(\Throwable){}return ['controls_installed'=>self::available(),'database'=>$database,'cache'=>$cacheReady,'disk_used_percent'=>$disk&&$free!==false?round((1-$free/$disk)*100,1):null,'php_version'=>PHP_VERSION,'app_environment'=>config('app.env'),'updated_at'=>self::available()?DB::table('system_controls')->max('updated_at'):null]; }
 private static function cast(?string $value,string $type):mixed{return $type==='boolean'?filter_var($value,FILTER_VALIDATE_BOOLEAN):(string)$value;}
}
