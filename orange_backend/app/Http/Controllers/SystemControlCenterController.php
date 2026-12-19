<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use App\Models\AppData;
use App\Services\AdminMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

/** Safe, reasoned controls for the settings workspace. Secrets stay outside the UI. */
final class SystemControlCenterController extends Controller
{
    private const FEATURES = [
        'is_dating' => 'Dating experience',
        'is_social_media' => 'Social experience',
        'include_fake_user_in_matching' => 'Include test profiles in matching',
        'sms_otp_enabled' => 'SMS OTP registration',
    ];

    public function index(Request $request)
    {
        $app = AppData::first();
        $features = collect(self::FEATURES)->mapWithKeys(fn ($label, $key) => [$key => [
            'label' => $label, 'enabled' => $app && (bool) ($app->{$key} ?? false),
        ]]);
        return view('system-control-center', [
            'appdata' => $app, 'features' => $features, 'health' => $this->snapshot(),
            'routing' => Schema::hasTable('payment_routing') ? DB::table('payment_routing')->find(1) : null,
            'activity' => Schema::hasTable('admin_activity_logs') ? AdminActivityLog::latest('created_at')->limit(20)->get() : collect(),
            'mfaVerified' => AdminMfa::verified($request),
            'systemControls' => \App\Services\SystemControl::all(),
            'systemDefinitions' => \App\Services\SystemControl::DEFINITIONS,
            'controlHealth' => \App\Services\SystemControl::snapshot(),
            'paymentChecks' => app(\App\Services\ObPay::class)->checks(),
            'paymentAllowed' => PaymentRoutingController::permitted($request),
            'paymentFresh' => time() - (int)$request->session()->get('admin_mfa_at') <= 600,
        ]);
    }

    public function feature(Request $request)
    {
        abort_unless(AdminMfa::verified($request), 403, 'Fresh administrator MFA is required for control changes.');
        $data = $request->validate([
            'key' => 'required|string|in:' . implode(',', array_keys(self::FEATURES)),
            'enabled' => 'required|boolean', 'reason' => 'required|string|min:5|max:255', 'confirmed' => 'accepted',
        ]);
        $app = AppData::firstOrFail(); $key = $data['key']; $new = (bool) $data['enabled'];
        $old = (bool) ($app->{$key} ?? false);
        if ($old === $new) return response()->json(['status' => true, 'message' => 'No change was needed.', 'enabled' => $new]);
        DB::transaction(function () use ($app, $key, $new, $old, $data) {
            $locked = AppData::whereKey($app->getKey())->lockForUpdate()->firstOrFail();
            $locked->{$key} = $new; $locked->save();
            AdminActivityLog::record('control.feature.update', 'appdata', $locked->getKey(), json_encode([
                'key' => $key, 'from' => $old, 'to' => $new, 'reason' => $data['reason'],
            ], JSON_THROW_ON_ERROR));
        });
        $message = self::FEATURES[$key] . ' updated.';
        if (!$request->expectsJson()) return back()->with('success', $message);
        return response()->json(['status' => true, 'message' => $message, 'enabled' => $new]);
    }

    public function health() { return response()->json(['status' => true, 'data' => $this->snapshot()]); }

    private function snapshot(): array
    {
        $count = static function (string $table, ?callable $where = null): int {
            try { if (!Schema::hasTable($table)) return 0; $q = DB::table($table); if ($where) $where($q); return (int) $q->count(); }
            catch (\Throwable) { return 0; }
        };
        $total = @disk_total_space(base_path()); $free = @disk_free_space(base_path());
        return [
            'server_time_utc' => now('UTC')->toIso8601String(),
            'disk_used_percent' => $total && $free !== false ? round((1 - $free / $total) * 100, 1) : null,
            'users' => $count('users'), 'active_users' => $count('users', fn ($q) => $q->where('is_block', 0)),
            'pending_topups' => $count('commerce_orders', fn ($q) => $q->where('kind', 'topup')->where('status', 'pending')),
            'cleanup_open' => $count('account_cleanup_tasks', fn ($q) => $q->whereNull('completed_at')),
            'cleanup_review' => $count('account_cleanup_tasks', function ($q) { if (Schema::hasColumn('account_cleanup_tasks', 'review_at')) $q->whereNotNull('review_at'); else $q->where('attempts', '>=', 8); }),
            'webhook_review' => $count('obpay_webhook_events', fn ($q) => $q->where('state', 'review')),
            'payment_provider' => Schema::hasTable('payment_routing') ? (DB::table('payment_routing')->where('id', 1)->value('provider') ?: 'unknown') : 'migration pending',
            'obpay_approved' => (bool) config('payments.obpay.approved', false), 'replay_enabled' => (bool) config('discovery.replay_enabled', false),
            'system_controls' => \App\Services\SystemControl::all(),
        ];
    }
}
