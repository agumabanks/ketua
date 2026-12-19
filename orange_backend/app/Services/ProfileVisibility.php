<?php
namespace App\Services;

use App\Models\Users;
use Illuminate\Database\Eloquent\Builder;

/** One viewer policy for discovery, content and follows. Conversations retain their own participant policy. */
class ProfileVisibility
{
    public static function ids(?string $value): array
    {
        return array_values(array_filter(array_map('intval', explode(',', $value ?? '')), fn ($id) => $id > 0));
    }

    public static function query(Users $viewer, ?Builder $query = null): Builder
    {
        $query ??= Users::query();
        if(\Illuminate\Support\Facades\Schema::hasColumn('users','qa_coin_mode'))$query->where('qa_coin_mode',(bool)$viewer->qa_coin_mode);
        $query->where('is_block', 0)->where('anonymous', 0)
            ->whereDate('dob', '<=', now()->subYearsNoOverflow(18)->toDateString())
            ->whereNotIn('id', array_merge(self::ids($viewer->blocked_users), self::ids($viewer->hidden_user_ids)))
            ->whereRaw("FIND_IN_SET(?, COALESCE(blocked_users, '')) = 0", [$viewer->id]);
        return $query->whereNotIn('id', function ($hidden) use ($viewer) {
            $hidden->select('premium_usage.user_id')->from('premium_usage')->where('incognito', true)
                ->whereIn('user_id', function ($subscriptions) {
                    $subscriptions->select('user_id')->from('subscriptions')->whereIn('plan', ['gold', 'pro'])
                        ->where(function ($status) {
                            $status->where('status', 'active')->orWhere(function ($cancelled) {
                                $cancelled->where('status', 'cancelled')->whereNotNull('expires_at');
                            });
                        })->where(fn ($expiry) => $expiry->whereNull('expires_at')->orWhere('expires_at', '>', now()));
                })->whereNotIn('user_id', fn ($liked) => $liked->select('my_user_id')->from('like_profiles')->where('user_id', $viewer->id));
        });
    }

    public static function discovery(Users $viewer, ?Builder $query = null): Builder
    {
        $query = self::query($viewer, $query);
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'discovery_banned')) $query->where('discovery_banned', false);
        return $query;
    }

    public static function allows(Users $viewer, ?Users $profile): bool
    {
        if (!$profile) return false;
        if ((int) $viewer->id === (int) $profile->id) return true;
        return self::query($viewer)->whereKey($profile->id)->exists();
    }
}
