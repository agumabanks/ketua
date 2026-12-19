<?php
namespace App\Services;

use App\Models\Users;
use Illuminate\Support\Facades\{Cache, DB};

class DeviceTokens
{
    /** One installation belongs to only one signed-in account. */
    public static function assign(Users $user, ?string $token): void
    {
        if (!$token || $token === 'No Token') return;
        Cache::lock('push-owner:'.hash('sha256', $token), 15)->block(5, function () use ($user, $token) {
            DB::transaction(function () use ($user, $token) {
                Users::where('device_token', $token)->where('id', '!=', $user->id)->update(['device_token'=>null]);
                Users::whereKey($user->id)->update(['device_token'=>$token]);
                $user->device_token = $token;
            });
        });
    }
}
