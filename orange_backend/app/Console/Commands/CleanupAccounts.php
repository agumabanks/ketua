<?php

namespace App\Console\Commands;

use App\Services\AccountDeletion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupAccounts extends Command
{
    protected $signature = 'accounts:cleanup {--status : Report aggregate counts without performing deletions}';
    protected $description = 'Process due cleanup tasks or check the backlog';

    public function handle(): int
    {
        if (!$this->option('status')) $this->info(AccountDeletion::clean().' cleanup tasks completed.');
        $open = DB::table('account_cleanup_tasks')->whereNull('completed_at');
        $review = \Illuminate\Support\Facades\Schema::hasColumn('account_cleanup_tasks','review_at')
            ? (clone $open)->whereNotNull('review_at')->count()
            : (clone $open)->where('attempts','>=',8)->count();
        $overdue = (clone $open)->where('created_at', '<=', now()->subDay())->count();
        $this->line("Open {$open->count()}, review {$review}, overdue {$overdue}");
        if ($review || $overdue) {
            $this->error('Cleanup backlog requires operator review.');
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
