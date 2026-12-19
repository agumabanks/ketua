<?php
namespace App\Services;
use Illuminate\Support\Facades\Http;
class LiveMedia {
 private function settings():array { $p='/var/lib/ketua-secrets/livekit.json';return is_file($p)?json_decode(file_get_contents($p),true):[]; }
 public function configured():bool {$s=$this->settings();return !empty($s['enabled'])&&!empty($s['key'])&&!empty($s['secret']);}
 public function url():string {return $this->settings()['public_url']??'wss://ketua.sanaa.co';}
 public function token(string $identity,array $grant,string $name=''):string {
  $s=$this->settings();if(!$this->configured())throw new \DomainException('Live hosting is being prepared. Please try again later.');
  return self::sign($s['key'],$s['secret'],$identity,$grant,$name);
 }
 public static function sign(string $key,string $secret,string $identity,array $grant,string $name=''):string {
  $b=fn($v)=>rtrim(strtr(base64_encode($v),'+/','-_'),'=');$now=time();
  $v=$b(json_encode(['alg'=>'HS256','typ'=>'JWT'])).'.'.$b(json_encode(['iss'=>$key,'sub'=>$identity,'name'=>$name,'nbf'=>$now-5,'iat'=>$now,'exp'=>$now+120,'video'=>$grant]));
  return $v.'.'.$b(hash_hmac('sha256',$v,$secret,true));
 }
 public function broadcast(string $room,array $data):void {
  $r=Http::withToken($this->token('ketua-server',['roomAdmin'=>true,'room'=>$room]))->connectTimeout(1)->timeout(2)->post('http://127.0.0.1:7880/twirp/livekit.RoomService/SendData',['room'=>$room,'data'=>base64_encode(json_encode($data)),'kind'=>'RELIABLE','topic'=>'ketua.live.events']);$r->throw();
 }
 public function call(string $method,array $body):array {
  $room=$body['room']??$body['name']??'';
  $grant=in_array($method,['CreateRoom','DeleteRoom'],true)?['roomCreate'=>true]:['roomAdmin'=>true,'room'=>$room];
  $r=Http::withToken($this->token('ketua-server',$grant))->timeout(10)->post('http://127.0.0.1:7880/twirp/livekit.RoomService/'.$method,$body);
  if(in_array($method,['DeleteRoom','RemoveParticipant'],true) && $r->status()===404)return [];
  $r->throw();return $r->json()??[];
 }
}
