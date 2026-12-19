<?php

namespace App\Console\Commands;

use App\Models\Users;
use App\Services\MobileTokens;
use Illuminate\Console\Command;
use Laravel\Sanctum\PersonalAccessToken;

class LimitMobileTokens extends Command
{
    protected $signature = 'security:limit-mobile-tokens {--dry-run}';
    protected $description = 'Cap existing mobile sessions at the new expiry without extending shorter sessions.';

    public function handle(): int
    {
        $deadline = MobileTokens::deadline();
        $query = PersonalAccessToken::where('tokenable_type', (new Users())->getMorphClass())
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $deadline));
        $count = $this->option('dry-run') ? $query->count() : $query->update(['expires_at' => $deadline]);
        $this->info(($this->option('dry-run') ? 'Would cap' : 'Capped')." {$count} mobile sessions. Existing earlier expiries are unchanged.");
        return self::SUCCESS;
    }
}
