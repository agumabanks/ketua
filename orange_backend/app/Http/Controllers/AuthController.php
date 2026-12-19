<?php

namespace App\Http\Controllers;

use App\Services\SystemControl;

use App\Models\AppData;
use App\Models\Myfunction;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

/**
 * K01/K04/K05/K12 — Authenticated entry points for the mobile API.
 *
 * Issues per-user Sanctum bearer tokens. Social-login registration keys off a
 * provider identity and NEVER stores or compares a plaintext password.
 *
 * IMPORTANT (mission rule): authentication and login here never set
 * `is_verified`. Identity verification is a separate, admin-approved flow
 * (VerificationRequest) and is never granted by login or payment.
 */
class AuthController extends Controller
{
    /**
     * Register or sign-in a user via a VERIFIED identity provider.
     * POST /api/auth/register  { id_token, fullname?, device_token?, device_type?, login_type? }
     *
     * SECURITY: the acting identity is taken from a server-verified provider
     * token (Firebase ID token), NEVER from a client-supplied `identity` string.
     * Without a valid id_token, no app token is issued. (A testing-only escape
     * hatch exists behind KETUA_ALLOW_UNVERIFIED_REGISTER for the isolated
     * test suite; it is OFF in production.)
     */
    public function register(Request $request)
    {
        if (!SystemControl::get('new_registrations_enabled', true)) return response()->json(['status'=>false,'message'=>'New registrations are temporarily paused.'], 503);
        $allowUnverified = app()->environment('testing')
            && config('database.connections.mysql.database') === 'ketua_test'
            && (bool) config('ketua.allow_unverified_register', false);

        $identity = null;
        $verifiedName = null;
        $verifiedUid = null;
        $verifiedPhone = null;

        if ($request->filled('id_token') && (!is_string($request->input('id_token')) || strlen($request->input('id_token')) > 16384)) return response()->json(['status'=>false,'message'=>'Invalid identity token.'],422);

        if ($request->filled('id_token')) {
            $claims = IdentityProviderController::verifyFirebaseIdToken($request->input('id_token'));
            if ($claims === null || empty($claims['identity'])) {
                return response()->json(['status' => false, 'message' => 'Invalid or expired identity token.'], 401);
            }
            $identity = $claims['identity'];
            $verifiedName = $claims['name'];
            $verifiedUid = $claims['uid'];
            $verifiedPhone = $claims['phone_number'] ?? null;
            if ($this->deletedProviderIdentity($verifiedUid)) return response()->json(['status'=>false,'message'=>'This sign-in was deleted. Sign in again with your provider after cleanup completes.'],403);
        } elseif ($allowUnverified) {
            // Testing only. Never enabled in production.
            $validator0 = Validator::make($request->all(), ['identity' => 'required|string|max:255']);
            if ($validator0->fails()) {
                return response()->json(['status' => false, 'message' => $validator0->errors()->first()]);
            }
            $identity = $request->input('identity');
        } else {
            return response()->json([
                'status'  => false,
                'message' => 'A verified identity token (id_token) is required.',
            ], 401);
        }

        $validator = Validator::make($request->all(), [
            'fullname'      => 'nullable|string|max:255',
            'device_token'  => 'nullable|string|max:4096',
            'device_type'   => 'nullable|string|in:1,2',
            'login_type'    => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()]);
        }

        $appData = AppData::first();
        $freeCoins = (int) ($appData->new_user_free_coins ?? 0);

        $user = Users::where('identity', $identity)->first();
        if (($claims['sign_in_provider'] ?? null) === 'phone' && is_string($verifiedPhone)) {
            $phoneAccount = Users::where('identity','phone:'.hash('sha256',$verifiedPhone))->first();
            if ($phoneAccount) $user = $phoneAccount;
        }
        if ($user === null && $verifiedUid) {
            $user = Users::where('firebase_uid', $verifiedUid)->first();
        }

        if ($user !== null && (int) $user->is_block === 1) {
            return response()->json(['status' => false, 'message' => 'Account unavailable.'], 403);
        }

        // A provider session from before a phone password reset must not mint
        // replacement app tokens after the old app sessions were revoked.
        if ($user && str_starts_with((string)$user->identity,'phone:') && $verifiedUid) {
            if (($claims['sign_in_provider'] ?? null) !== 'phone'
                || $verifiedPhone !== $user->phone_number
                || ($user->phone_verified_at && ($claims['auth_time'] ?? 0) < \Carbon\Carbon::parse($user->phone_verified_at)->timestamp)) {
                return response()->json(['status'=>false,'message'=>'Use your password or verify your phone again.'],401);
            }
        }
        $isNew = false;
        if ($user === null) {
            $isNew = true;
            $user = new Users();
            $user->identity     = $identity;
            $user->fullname     = Myfunction::customReplace($verifiedName ?? $request->fullname ?? 'User');
            // The stock scaffold requires name/email/password NOT NULL. Populate
            // them deterministically from the verified identity WITHOUT storing a
            // usable password (random hash). Auth is token-based, not password.
            $user->name         = $identity;
            $user->email        = filter_var($identity, FILTER_VALIDATE_EMAIL)
                ? $identity
                : $identity . '@ketua.local';
            $user->password     = Hash::make(\Illuminate\Support\Str::random(32));
            $user->wallet       = $freeCoins;
            $user->total_collected = $freeCoins;
            $user->coins        = $freeCoins;
            $user->username     = $this->generateUniqueUsername();
            $user->is_verified  = 0;   // never auto-verified
            $user->can_go_live  = 0;
            $user->is_fake      = 0;
            $user->created_at   = now();
            $user->updated_at   = now();
        }

        if ($verifiedUid) $user->firebase_uid = $verifiedUid;
        if (is_string($verifiedPhone) && preg_match('/^\+[1-9][0-9]{7,14}$/', $verifiedPhone)) {
            $user->phone_number = $verifiedPhone;
            $user->phone_verified_at = now();
        }
        $user->device_type  = $request->device_type ?? $user->device_type;
        $user->login_type   = $request->login_type ?? $user->login_type;
        $user->save();
        \App\Services\DeviceTokens::assign($user, $request->device_token);

        $token = \App\Services\MobileTokens::issue($user);

        $user->load('images');

        return response()->json([
            'status'  => true,
            'message' => $isNew ? 'Registered successfully.' : 'Logged in successfully.',
            'is_new'  => $isNew,
            'token'   => $token,
            'data'    => $user,
        ]);
    }

    /** Number-first routing only: never authenticates or returns account details. */
    public function resolvePhone(Request $request)
    {
        $number = $this->normalizedPhone($request);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $number)) {
            return response()->json(['status'=>false,'message'=>'Enter a phone number with its country code.'],422);
        }
        // Older phone accounts may have only the deterministic identity hash;
        // phone_number is encrypted and must never be used in a SQL lookup.
        $exists = Users::where('identity', 'phone:' . hash('sha256', $number))->exists();
        return response()->json([
            'status' => true,
            'next' => $exists ? 'password' : 'register',
            'can_register' => !$exists,
            'sms_otp_enabled' => $this->phoneOtpEnabled(),
        ]);
    }

    /** Create a phone/password account using the admin registration policy. */
    public function registerPhone(Request $request)
    {
        if (!SystemControl::get('new_registrations_enabled', true)) return response()->json(['status'=>false,'message'=>'New registrations are temporarily paused.'], 503);
        $number = $this->normalizedPhone($request);
        $request->merge(['phone' => $number]);
        $v = Validator::make($request->all(), [
            'phone' => ['required', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'password' => 'required|string|min:12|max:128|confirmed',
            'fullname' => 'required|string|min:2|max:100',
            'device_token' => 'nullable|string|max:4096',
            'id_token' => 'nullable|string|max:16384',
        ]);
        if ($v->fails()) return response()->json(['status' => false, 'message' => $v->errors()->first()], 422);
        $claims = null;
        if ($this->phoneOtpEnabled() || $request->filled('id_token')) {
            if (!$request->filled('id_token')) return response()->json(['status'=>false,'code'=>'phone_verification_required','message'=>'Verify your number by SMS to create a phone account.'],426);
            $claims = IdentityProviderController::verifyFirebaseIdToken((string)$request->id_token);
            if (!$claims || ($claims['phone_number'] ?? null) !== $number
                || ($claims['sign_in_provider'] ?? null) !== 'phone'
                || ($claims['auth_time'] ?? 0) < time()-600) {
                return response()->json(['status'=>false,'message'=>'Verify this phone number with a fresh SMS code before registering.'],422);
            }
            if ($this->deletedProviderIdentity($claims['uid'])) return response()->json(['status'=>false,'message'=>'Verify a fresh sign-in after account deletion completes.'],403);
        }
        $identity = 'phone:' . hash('sha256', $number);
        if (Users::where('identity', $identity)->exists()) {
            return response()->json(['status' => false, 'message' => 'Unable to register. Try signing in or contact support.'], 409);
        }
        try {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($request,$number,$claims,$identity) {
                $user = new Users();
                $user->identity = $identity;
                $user->name = $identity;
                // The unique email column also prevents concurrent duplicate accounts.
                $user->email = hash('sha256', $number) . '@phone.ketua.local';
                $user->fullname = Myfunction::customReplace($request->fullname);
                $user->password = Hash::make($request->password);
                $user->username = $this->generateUniqueUsername();
                $user->wallet = $user->coins = $user->total_collected = 0;
                $user->is_verified = $user->can_go_live = $user->is_fake = 0;
                $user->login_type = 4;
                $user->created_at = now();
                $user->updated_at = now();
                $user->firebase_uid = $claims['uid'] ?? null;
                $user->phone_verified_at = $claims ? now() : null;
                $user->phone_number = $number;
                $user->save();
                \App\Services\DeviceTokens::assign($user, $request->device_token);
                $token = \App\Services\MobileTokens::issue($user);
                $user->load('images');
                return response()->json(['status' => true, 'message' => 'Registered successfully.', 'token' => $token, 'data' => $user]);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return response()->json(['status' => false, 'message' => 'Unable to register. Try signing in or contact support.'], 409);
        }
    }

    public function loginPhone(Request $request)
    {
        $number = $this->normalizedPhone($request);
        if (!preg_match('/^\+[1-9][0-9]{7,14}$/', $number)) {
            return response()->json(['status' => false, 'message' => 'Enter a phone number with its country code.'], 422);
        }
        $request->merge(['identity' => 'phone:' . hash('sha256', $number)]);
        $response = $this->login($request);
        if ($response->getData(true)['status'] ?? false) {
            // Legacy accounts stored only the sign-in hash. Capture the supplied
            // number after password authentication; do not claim SMS verification.
            $user = Users::where('identity', $request->identity)->firstOrFail();
            if ($user->phone_number !== $number) {
                $user->phone_number = $number;
                $user->save();
            }
        }
        return $response;
    }

    /** Fresh SMS proof is required; reset revokes every existing app session. */
    public function resetPhonePassword(Request $request)
    {
        $number = $this->normalizedPhone($request);
        $request->merge(['phone'=>$number]);
        $v = Validator::make($request->all(), [
            'phone'=>['required','regex:/^\+[1-9][0-9]{7,14}$/'],
            'password'=>'required|string|min:12|max:128|confirmed',
            'id_token'=>'required|string|max:16384',
        ]);
        if ($v->fails()) return response()->json(['status'=>false,'message'=>$v->errors()->first()],422);
        $claims = IdentityProviderController::verifyFirebaseIdToken($request->id_token);
        if (!$claims || ($claims['phone_number'] ?? null) !== $number
            || ($claims['sign_in_provider'] ?? null) !== 'phone'
            || ($claims['auth_time'] ?? 0) < time()-600) {
            return response()->json(['status'=>false,'message'=>'Verify this number with a fresh SMS code to reset your password.'],422);
        }
        if ($this->deletedProviderIdentity($claims['uid'])) return response()->json(['status'=>false,'message'=>'This account is unavailable.'],403);
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $number, $claims) {
            $user = Users::where('identity','phone:'.hash('sha256',$number))->lockForUpdate()->first();
            if (!$user || (int)$user->is_block === 1) return response()->json(['status'=>false,'message'=>'This account is unavailable.'],403);
            $user->password = Hash::make($request->password);
            $user->firebase_uid = $claims['uid'];
            $user->phone_number = $number;
            $user->phone_verified_at = now();
            $user->device_token = null;
            $user->save();
            $user->tokens()->delete();
            return response()->json(['status'=>true,'message'=>'Password reset. Sign in with your new password.']);
        });
    }

    private function phoneOtpEnabled(): bool
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('appdata', 'sms_otp_enabled')) return true;
        return (bool) (\Illuminate\Support\Facades\DB::table('appdata')->value('sms_otp_enabled') ?? true);
    }

    private function normalizedPhone(Request $request): string
    {
        $phone = $request->input('phone');
        return is_string($phone) ? preg_replace('/[\s()\-]/', '', $phone) : '';
    }

    /**
     * Password login (for accounts that have a real password set, e.g. admins
     * created via the panel). Compares with Hash::check — never plaintext.
     * POST /api/auth/login { identity, password }
     */
    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'identity' => 'required|string|max:255',
            'password' => 'required|string|max:128',
            'device_token' => 'nullable|string|max:4096',
            'device_type' => 'nullable|string|in:1,2',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()]);
        }

        $user = Users::where('identity', $request->identity)->first();

        // Must exist, have a real (bcrypt) password, and match.
        if (!$user || (int) $user->is_block === 1 || !$this->hasRealPassword($user) || !Hash::check($request->password, $user->password)) {
            return response()->json(['status' => false, 'message' => 'Invalid credentials']);
        }

        if ($request->filled('device_token')) {
            $user->device_type  = $request->device_type ?? $user->device_type;
            $user->save();
        }

        \App\Services\DeviceTokens::assign($user, $request->device_token);
        $token = \App\Services\MobileTokens::issue($user);
        $user->load('images');

        return response()->json([
            'status'  => true,
            'message' => 'Login successful',
            'token'   => $token,
            'data'    => $user,
        ]);
    }

    /**
     * Logout: revoke the current token.
     * POST /api/auth/logout  (auth)
     */
    public function logout(Request $request)
    {
        $user = auth('app_users')->user();
        if ($user) { $user->device_token=null; $user->save(); }
        if ($user && $user->currentAccessToken()) {
            $user->currentAccessToken()->delete();
        }
        return response()->json(['status' => true, 'message' => 'Logged out successfully.']);
    }

    public function sessions()
    {
        $me = auth('app_users')->user();
        return response()->json(['status'=>true,'data'=>$me->tokens()->orderByDesc('id')->get(['id','name','created_at','last_used_at','expires_at'])->map(fn ($token)=>array_merge($token->toArray(), ['current'=>$token->id===$me->currentAccessToken()?->id]))]);
    }

    public function revokeSessions(Request $request)
    {
        $request->validate(['id'=>'nullable|integer|min:1']);
        $me = auth('app_users')->user();
        $query = $me->tokens()->where('id','!=',$me->currentAccessToken()?->id);
        if ($request->filled('id')) $query->where('id',$request->id);
        $query->delete();
        return response()->json(['status'=>true,'message'=>'Other sessions revoked.']);
    }

    /**
     * Heuristic: distinguish a real bcrypt password from the random hash we set
     * for social-login accounts. Both are bcrypt, so we instead mark social
     * accounts by a sentinel. Simpler & safe: treat all as password-capable and
     * rely on Hash::check — a random 32-char secret will simply never match.
     */
    private function deletedProviderIdentity(string $uid): bool
    {
        return \Illuminate\Support\Facades\Schema::hasTable('account_cleanup_tasks')
            && \Illuminate\Support\Facades\DB::table('account_cleanup_tasks')->where('identity_hash',hash('sha256',$uid))->exists();
    }

    private function hasRealPassword(Users $user): bool
    {
        return !empty($user->password) && \Illuminate\Support\Str::startsWith($user->password, '$2y$');
    }

    private function generateUniqueUsername(): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz0123456789';
        do {
            $username = '';
            for ($i = 0; $i < 8; $i++) {
                $username .= $characters[random_int(0, strlen($characters) - 1)];
            }
        } while (Users::where('username', $username)->exists());
        return $username;
    }
}
