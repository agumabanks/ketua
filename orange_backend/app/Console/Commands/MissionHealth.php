<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Cache, DB, Schema};

final class MissionHealth extends Command
{
    protected $signature = 'operations:health {--json : Print machine-readable aggregate counts}';
    protected $description = 'Check operational backlogs without contacting providers or changing records';

    public function handle(): int
    {
        $tasks = DB::table('account_cleanup_tasks')->whereNull('completed_at');
        $pending = DB::table('commerce_orders')->where('kind', 'topup')->where('status','pending');
        $routing = Schema::hasTable('payment_routing');
        $inbox = Schema::hasTable('obpay_webhook_events');
        $active = $routing && DB::table('payment_routing')->where('id', 1)->value('provider') === 'obpay';
        $checks = [
            'cleanup_overdue' => (clone $tasks)->where('created_at', '<=', now()->subDay())->count(),
            'cleanup_review' => Schema::hasColumn('account_cleanup_tasks','review_at')
                ? $tasks->whereNotNull('review_at')->count() : $tasks->where('attempts','>=',8)->count(),
            'topups_overdue' => (clone $pending)->where('created_at','<=',now()->subMinutes(30))->count(),
            'topups_missing_tracking' => (clone $pending)->whereNull('tracking_id')->where('created_at','<=',now()->subMinutes(5))->count(),
            'topups_missing_user' => (clone $pending)->whereNotExists(fn($q) => $q->selectRaw('1')->from('users')
                ->whereColumn('users.id', 'commerce_orders.user_id'))->count(),
            'topups_for_review' => $routing ? DB::table('commerce_orders')->where('kind','topup')->whereNotNull('payment_review')->count() : 0,
            'webhooks_for_review' => $inbox ? DB::table('obpay_webhook_events')->where('state','review')->count() : 0,
            'webhooks_overdue' => $inbox ? DB::table('obpay_webhook_events')->where('state','queued')->where('next_attempt_at','<',now()->subMinutes(10))->count() : 0,
            'obpay_worker_missing' => (int) ($active && (!$inbox || !Cache::has('obpay:inbox:heartbeat'))),
        ];
        $bytes = disk_total_space(base_path());
        $used = $bytes ? round((1 - disk_free_space(base_path()) / $bytes) * 100, 1) : null;
        $ok = array_sum($checks) === 0 && $used !== null && $used < 85;
        if ($this->option('json')) {
            $this->line(json_encode(['ok'=>$ok,'disk_used_percent'=>$used,'checks'=>$checks], JSON_THROW_ON_ERROR));
        } else {
            foreach ($checks as $key=>$count) $this->line("$key $count");
            $this->line("disk_used_percent $used");
        }
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
