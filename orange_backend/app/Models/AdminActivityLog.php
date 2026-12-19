<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Admin activity audit log entry.
 *
 * Use the static record() helper to append entries:
 *   AdminActivityLog::record('user.block', 'user', $userId, 'Blocked user #12');
 * Logging is best-effort: a failure inside record() is swallowed so it can
 * never break the admin action that triggered it.
 */
class AdminActivityLog extends Model
{
    protected $table = 'admin_activity_logs';

    public $timestamps = false;

    protected $fillable = [
        'admin_user',
        'action',
        'target_type',
        'target_id',
        'description',
        'ip_address',
        'created_at',
    ];

    /**
     * Record an admin action. Never throws.
     */
    public static function record(
        string $action,
        ?string $targetType = null,
        $targetId = null,
        ?string $description = null
    ): void {
        try {
            self::create([
                'admin_user'  => session('user_name'),
                'action'      => $action,
                'target_type' => $targetType,
                'target_id'   => $targetId !== null ? (string) $targetId : null,
                'description' => $description,
                'ip_address'  => request() ? request()->ip() : null,
                'created_at'  => now(),
            ]);
        } catch (\Throwable $e) {
            // Logging must never break the underlying admin action.
        }
    }
}
