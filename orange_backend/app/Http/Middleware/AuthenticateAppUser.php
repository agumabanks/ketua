<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

/**
 * K01 — Per-user authentication for the mobile API.
 *
 * Resolves the acting user from a Sanctum bearer token (guard `app_users`).
 * Controllers must read the identity from `auth('app_users')->user()` and MUST
 * NOT trust a client-supplied `user_id` for ownership/balance decisions.
 *
 * Returns 401 JSON when the token is missing/invalid, and 403 when the
 * account is blocked.
 */
class AuthenticateAppUser
{
    public function handle(Request $request, Closure $next)
    {
        $user = auth('app_users')->user();

        if (!$user) {
            return new JsonResponse([
                'status'  => false,
                'message' => 'Unauthenticated. A valid bearer token is required.',
            ], 401);
        }

        // Blocked accounts cannot use the API.
        if ((int) $user->is_block === 1) {
            return new JsonResponse([
                'status'  => false,
                'message' => 'Your account has been blocked.',
            ], 403);
        }

        // Existing sessions keep access to setup/support. Social actions require an adult profile.
        $setup = ['api/auth/me','api/auth/logout','api/auth/sessions','api/auth/sessions/revoke',
            'api/updateProfile','api/fetchMyUserProfile','api/getUserDetails','api/deleteMyAccount',
            'api/logOutUser','api/profile/completeness','api/notifications/device-token',
            'api/account/wallet','api/payments/status','api/reservations','api/reservations/cancel',
            'api/updateUserBlockList','api/fetchBlockedProfiles','api/onOffNotification',
            'api/onOffShowMeOnMap','api/onOffAnonymous','api/onOffVideoCalls',
            'api/addUserReport','api/reportPost','api/getUserNotifications'];
        $ownProfile = $request->path() === 'api/getProfile' && (int)$request->input('user_id') === (int)$user->id;
        $adult = false;
        try { $adult = $user->dob && \Carbon\Carbon::parse($user->dob)->startOfDay()->lte(now()->subYearsNoOverflow(18)->startOfDay()); } catch (\Throwable $e) {}
        if (!$adult && !$ownProfile && !in_array($request->path(), $setup, true)) {
            return new JsonResponse(['status'=>false,'code'=>'profile_required','message'=>'Complete your date of birth in profile setup. You must be 18 or older to use this feature.'], 403);
        }
        $token = $user->currentAccessToken();
        if ($token instanceof \Laravel\Sanctum\PersonalAccessToken) {
            \App\Services\MobileTokens::cap($token);
        }

        // Make the authenticated user's id available to controllers via a
        // request attribute as a convenience (still prefer the guard).
        $request->attributes->set('auth_user_id', $user->id);

        return $next($request);
    }
}
