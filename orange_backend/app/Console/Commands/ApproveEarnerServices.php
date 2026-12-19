<?php
namespace App\Console\Commands;
use Illuminate\Console\Command;
use App\Services\EarnerApprovals;
class ApproveEarnerServices extends Command {
 protected $signature='earnings:approve-services';
 protected $description='Approve eligible scheduled earning services and deliver decision notifications';
 public function handle():int {
  $this->info('Services approved: '.EarnerApprovals::processDue());
  $this->info('Decision notifications delivered: '.EarnerApprovals::deliverNotices());return 0;
 }
}
