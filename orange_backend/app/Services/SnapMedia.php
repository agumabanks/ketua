<?php
namespace App\Services;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class SnapMedia {
 public static function store(UploadedFile $input,string $kind):string {
  $temporary=tempnam(sys_get_temp_dir(),'ketua-snap-');
  if($temporary===false)throw new \RuntimeException('Private media storage unavailable.');
  $output=$temporary.($kind==='video'?'.mp4':'.jpg');
  try {
   $args=['ffmpeg','-nostdin','-v','error','-y','-i',$input->getRealPath(),'-map_metadata','-1','-map_metadata:s','-1','-map_chapters','-1'];
   if($kind==='video')$args=array_merge($args,['-map','0:v:0','-map','0:a:0?','-vf',"scale=w='min(1280,max(2,iw))':h='min(1280,max(2,ih))':force_original_aspect_ratio=decrease:force_divisible_by=2",'-c:v','libx264','-preset','veryfast','-crf','24','-c:a','aac','-b:a','128k','-t','30','-movflags','+faststart']);
   else $args=array_merge($args,['-frames:v','1','-vf',"scale=w='min(1600,max(2,iw))':h='min(1600,max(2,ih))':force_original_aspect_ratio=decrease:force_divisible_by=2",'-q:v','2','-an']);
   $args[]=$output;
   (new Process($args))->setTimeout(75)->mustRun();
   if(!is_file($output)||filesize($output)<1||filesize($output)>20*1024*1024)throw new \RuntimeException('Snap is too large.');
   $path=Storage::disk('local')->putFileAs('chat_media',new \Illuminate\Http\File($output),bin2hex(random_bytes(20)).($kind==='video'?'.mp4':'.jpg'));
   if(!$path)throw new \RuntimeException('Could not save the Snap.');
   return $path;
  } finally { @unlink($temporary);@unlink($output); }
 }
}
