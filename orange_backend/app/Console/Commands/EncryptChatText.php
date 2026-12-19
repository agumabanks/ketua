<?php

namespace App\Console\Commands;

use App\Casts\EncryptedChatText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EncryptChatText extends Command
{
    protected $signature = 'security:encrypt-chat-text {--dry-run}';
    protected $description = 'Encrypt legacy chat text and inbox previews at rest. This is not end-to-end encryption.';

    public function handle(): int
    {
        $count = 0;
        foreach (['messages' => 'body', 'conversations' => 'last_message'] as $table => $column) {
            DB::table($table)->select(['id', $column])->whereNotNull($column)
                ->where($column, 'not like', EncryptedChatText::PREFIX.'%')
                ->chunkById(200, function ($rows) use ($table, $column, &$count) {
                    foreach ($rows as $row) {
                        if ($this->option('dry-run')) { $count++; continue; }
                        // Compare-and-swap preserves edits/deletions that race
                        // the backfill; the new application encrypts new writes.
                        $count += DB::table($table)->where('id', $row->id)
                            ->where($column, $row->{$column})
                            ->update([$column => EncryptedChatText::encrypt($row->{$column})]);
                    }
                });
        }
        $this->info(($this->option('dry-run') ? 'Would encrypt' : 'Encrypted')." {$count} chat text fields.");
        return self::SUCCESS;
    }
}
