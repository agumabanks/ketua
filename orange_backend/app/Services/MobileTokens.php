<?php

namespace App\Services;

use App\Models\Users;
use Laravel\Sanctum\PersonalAccessToken;

class MobileTokens
{
    public static function deadline(): \Illuminate\Support\Carbon
    {
        return now()->addDays((int) config('security.mobile_token_days', 30));
    }

    public static function issue(Users $user): string
    {
        return $user->createToken('mobile', ['*'], self::deadline())->plainTextToken;
    }

    // Existing installs retain a finite migration window. Never extend a token
    // that already expires sooner, and never resurrect an expired session.
    public static function cap(PersonalAccessToken $token): void
    {
        $deadline = self::deadline();
        if (!$token->expires_at || $token->expires_at->gt($deadline)) {
            $token->forceFill(['expires_at' => $deadline])->save();
        }
    }
}
