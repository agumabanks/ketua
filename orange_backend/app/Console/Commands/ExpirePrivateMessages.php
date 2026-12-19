<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\PrivateMessages;
class ExpirePrivateMessages extends Command {
 protected $signature='chat:expire-private';
 protected $description='Remove expired private chat content and its private media.';
 public function handle():int {
  $count=0;do{$batch=PrivateMessages::purge(200);$count+=$batch;}while($batch===200&&$count<5000);
  $this->info("Expired private messages cleaned: $count");return self::SUCCESS;
 }
}
