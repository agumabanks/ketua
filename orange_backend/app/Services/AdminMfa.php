<?php

namespace App\Services;

use App\Models\{Admin, AdminSecurity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class AdminMfa
{
    public static function begin(Request $request, Admin $admin): void
    {
        $request->session()->flush();
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        $request->session()->put('admin_pending', [
            'id' => (int) $admin->id,
            'at' => time(),
            'password' => hash('sha256', $admin->user_password),
        ]);
    }

    public static function pending(Request $request): ?Admin
    {
        $pending = $request->session()->get('admin_pending');
        if (!is_array($pending) || time() - ($pending['at'] ?? 0) > config('security.admin_challenge_seconds', 300)) {
            $request->session()->forget(['admin_pending', 'admin_setup_secret']);
            return null;
        }
        $admin = Admin::find($pending['id'] ?? 0);
        if (!$admin || !in_array((int) $admin->user_type, [Admin::TYPE_ADMIN, Admin::TYPE_MARKETING], true)
            || !hash_equals(hash('sha256', $admin->user_password), (string) ($pending['password'] ?? ''))) {
            $request->session()->forget(['admin_pending', 'admin_setup_secret']);
            return null;
        }
        return $admin;
    }

    public static function setupSecret(Request $request): string
    {
        if (!$request->session()->has('admin_setup_secret')) {
            $secret = (new \PragmaRX\Google2FA\Google2FA())->generateSecretKey();
            $request->session()->put('admin_setup_secret', Crypt::encryptString($secret));
        }
        return Crypt::decryptString($request->session()->get('admin_setup_secret'));
    }

    public static function complete(Request $request, Admin $admin): void
    {
        $security = AdminSecurity::findOrFail($admin->id);
        $request->session()->forget(['admin_pending', 'admin_setup_secret']);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();
        $request->session()->put([
            'user_name' => $admin->user_name,
            'user_type' => (int) $admin->user_type,
            'admin_id' => (int) $admin->id,
            'admin_mfa_verified' => true,
            'admin_mfa_at' => time(),
            'admin_mfa_fingerprint' => hash('sha256', $security->getRawOriginal('secret')),
            'admin_password_fingerprint' => hash('sha256', $admin->user_password),
        ]);
    }

    public static function verified(Request $request): bool
    {
        if ($request->session()->get('admin_mfa_verified') !== true) return false;
        $admin = Admin::find($request->session()->get('admin_id'));
        $security = $admin ? AdminSecurity::find($admin->id) : null;
        return $admin && in_array((int) $admin->user_type, [Admin::TYPE_ADMIN, Admin::TYPE_MARKETING], true)
            && (int) $admin->user_type === (int) $request->session()->get('user_type')
            && $admin->user_name === $request->session()->get('user_name')
            && hash_equals(hash('sha256', $admin->user_password), (string) $request->session()->get('admin_password_fingerprint'))
            && $security
            && hash_equals(hash('sha256', $security->getRawOriginal('secret')), (string) $request->session()->get('admin_mfa_fingerprint'));
    }
}
