<?php

namespace App\Http\Controllers;

use App\Models\{Admin, AdminSecurity, AdminActivityLog};
use App\Services\AdminMfa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class AdminMfaController extends Controller
{
    public function show(Request $request)
    {
        $admin = AdminMfa::pending($request);
        if (!$admin) return redirect()->route('admin.login');
        $setup = !AdminSecurity::where('admin_id', $admin->id)->exists();
        return response()->view('login.mfa', [
            'setup' => $setup,
            'secret' => $setup ? AdminMfa::setupSecret($request) : null,
            'recoveryCodes' => [],
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function verify(Request $request)
    {
        $admin = AdminMfa::pending($request);
        if (!$admin) return redirect()->route('admin.login');
        $v = $request->validate(['code' => 'required|string|max:64']);
        $code = trim($v['code']);
        $recoveryCodes = DB::transaction(function () use ($admin, $request, $code) {
            // Lock the account too, so two simultaneous first enrollments cannot
            // replace one another or reuse a recovery code.
            $current = Admin::whereKey($admin->id)->lockForUpdate()->firstOrFail();
            if (!hash_equals($current->user_password, $admin->user_password)) abort(403);
            $security = AdminSecurity::where('admin_id', $admin->id)->lockForUpdate()->first();
            $totp = new Google2FA();
            $setup = !$security;
            if ($setup) {
                if (!$request->session()->has('admin_setup_secret')) $this->invalidCode();
                $security = new AdminSecurity(['admin_id' => $admin->id, 'secret' => AdminMfa::setupSecret($request)]);
            }
            $counter = preg_match('/^[0-9]{6}$/D', $code)
                ? $totp->verifyKeyNewer($security->secret, $code, $security->last_counter ?? 0, 1)
                : false;
            if ($counter === false) {
                if ($setup) $this->invalidCode();
                $hashes = $security->recovery_hashes;
                $matched = null;
                foreach ($hashes as $index => $hash) {
                    if (Hash::check(strtolower($code), $hash)) { $matched = $index; break; }
                }
                if ($matched === null) $this->invalidCode();
                unset($hashes[$matched]);
                $security->recovery_hashes = array_values($hashes);
            } else {
                $security->last_counter = $counter;
            }
            $codes = [];
            if ($setup) {
                for ($i = 0; $i < 10; $i++) $codes[] = bin2hex(random_bytes(5)).'-'.bin2hex(random_bytes(5));
                $security->recovery_hashes = array_map(fn ($value) => Hash::make($value), $codes);
                $security->confirmed_at = now();
            }
            $security->save();
            return $codes;
        });
        AdminMfa::complete($request, $admin);
        AdminActivityLog::record($recoveryCodes ? 'security.mfa.enrolled' : 'security.mfa.login', 'admin', $admin->id);
        if ($recoveryCodes) return response()->view('login.mfa', [
            'setup' => false, 'secret' => null, 'recoveryCodes' => $recoveryCodes,
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
        return redirect()->route(Admin::isMarketingType($admin->user_type) ? 'marketing.dashboard' : 'index');
    }

    private function invalidCode(): never
    {
        throw ValidationException::withMessages(['code' => 'The code is invalid or has already been used. Try the next authenticator code or an unused recovery code.']);
    }
}
