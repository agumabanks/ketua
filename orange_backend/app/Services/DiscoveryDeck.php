<?php

namespace App\Services;

use App\Models\{AppData, Users};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{DB, Schema};

/** Discovery filters shared by the admin count, the ordinary deck and eligible replay cards. */
final class DiscoveryDeck
{
    private Builder $base;
    public readonly bool $locationRequired;
    public readonly ?object $batch;

    public function __construct(private Users $user)
    {
        $id = $user->id;
        $gender = $user->gender_preferred ?? 3;
        $ageMin = max(18, (int)($user->age_preferred_min ?? 18));
        $ageMax = max($ageMin, (int)($user->age_preferred_max ?? 100));
        $query = ProfileVisibility::discovery($user)
            ->has('images')->where('id', '!=', $id)
            ->whereNotIn('id', DB::table('like_profiles')->select('user_id')->where('my_user_id', $id)->whereNotNull('user_id'))
            ->when($gender != 3, fn($q) => $q->where('gender', $gender))
            ->whereRaw('TIMESTAMPDIFF(YEAR, dob, CURDATE()) BETWEEN ? AND ?', [$ageMin, $ageMax]);
        if (in_array((int)$user->gender, [1,2], true)) {
            $query->where(fn($q) => $q->whereNull('gender_preferred')->orWhere('gender_preferred', 3)->orWhere('gender_preferred', $user->gender));
        }
        if ($user->dob) {
            $age = Carbon::parse($user->dob)->age;
            $query->where(fn($q) => $q->whereNull('age_preferred_min')->orWhere('age_preferred_min', '<=', $age))
                ->where(fn($q) => $q->whereNull('age_preferred_max')->orWhere('age_preferred_max', '>=', $age));
        }
        if (!(AppData::first()->include_fake_user_in_matching ?? false)) $query->where('is_fake', 0);
        $country = PremiumAccess::rules($id)->passport ? DB::table('premium_usage')->where('user_id', $id)->value('passport_country') : null;
        $this->locationRequired = !$country && !DiscoveryRadius::hasLocation($user);
        if ($country) $query->where('country', $country);
        else DiscoveryRadius::apply($query, $user);

        // A report remains a private pair exclusion even if a moderator closes the case.
        if (Schema::hasTable('discovery_suppressions')) {
            $query->whereNotIn('id', DB::table('discovery_suppressions')->select('target_id')->where('user_id', $id))
                ->whereNotIn('id', DB::table('discovery_suppressions')->select('user_id')->where('target_id', $id));
        }
        $this->base = $query;
        $this->batch = DiscoveryReplay::enabled() && DiscoveryReplay::eligibleViewer($user) ? DiscoveryReplay::latest($id) : null;
    }

    public function revision(): int
    {
        return (int)($this->batch->revision ?? 0);
    }

    /** At most one eligible pass per target. Never reveal unresolved legacy report targets. */
    private function passes(): Query
    {
        $id = $this->user->id;
        $latest = DB::table('swipe_actions')->where('user_id', $id)->where('rewound', false)
            ->groupBy('target_id')->selectRaw('MAX(id)');
        return DB::table('swipe_actions as p')->whereIn('p.id', $latest)->where('p.kind', 'pass')
            ->whereNotIn('p.target_id', DB::table('swipe_actions')->select('target_id')
                ->where('user_id', $id)->where('kind', 'star')->where('rewound', false))
            ->whereNotIn('p.target_id', DB::table('reports')->select('user_id')->where('type', 1)->whereNotNull('user_id'));
    }

    public function candidates(): array
    {
        return $this->passes()->whereIn('p.target_id', (clone $this->base)->select('users.id'))
            ->orderBy('p.target_id')->pluck('p.id','p.target_id')->all();
    }

    /** A later swipe consumes the grant permanently, even if subsequently rewound. */
    private function grants(): ?Query
    {
        $batch = $this->batch;
        if (!$batch || now()->gte($batch->expires_at)) return null;
        return $this->passes()->join('discovery_grants as g', 'g.pass_id', '=', 'p.id')
            ->whereColumn('g.target_id', 'p.target_id')->where('g.batch_id', $batch->id)
            ->whereNotIn('p.target_id', DB::table('swipe_actions')->select('target_id')
                ->where('user_id', $this->user->id)->where('id', '>', $batch->last_swipe_id))
            ->select('p.target_id');
    }

    public function replayAvailable(): bool
    {
        $grants = $this->grants();
        return $grants && (clone $this->base)->whereIn('id', $grants)->exists();
    }

    public function profiles(bool $includeReplay = false): Builder
    {
        $swiped = DB::table('swipe_actions')->select('target_id')->where('user_id', $this->user->id)->where('rewound', false);
        $grants = $includeReplay ? $this->grants() : null;
        return (clone $this->base)->where(function ($q) use ($swiped, $grants) {
            $q->whereNotIn('id', $swiped);
            if ($grants) $q->orWhereIn('id', $grants);
        });
    }
}
