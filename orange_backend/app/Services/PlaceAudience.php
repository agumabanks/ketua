<?php
namespace App\Services;

use Illuminate\Support\Facades\DB;

class PlaceAudience
{
    public static function visible($place, int $viewer): bool
    {
        if (!$place) return false;
        $user = DB::table('users')->find($viewer);
        $host = $place->owner_id ? DB::table('users')->find($place->owner_id) : null;
        return self::eligible($place, $user, $host);
    }

    public static function filter($places, int $viewer)
    {
        $user = DB::table('users')->find($viewer);
        $hosts = DB::table('users')->whereIn('id', $places->pluck('owner_id')->filter()->unique())->get()->keyBy('id');
        return $places->filter(fn($place) => self::eligible($place, $user, $hosts[$place->owner_id] ?? null))->values();
    }

    private static function eligible($place, $user, $host): bool
    {
        if (!$user || $user->is_block) return false;
        if (!$place->owner_id && ($user->qa_coin_mode ?? false)) return false;
        if (!$place->owner_id) return true;
        if (!$host || $host->is_block || (bool)($host->qa_coin_mode ?? false) !== (bool)($user->qa_coin_mode ?? false)) return false;
        return !in_array((string)$user->id, explode(',', (string)$host->blocked_users), true)
            && !in_array((string)$host->id, explode(',', (string)$user->blocked_users), true);
    }
}
