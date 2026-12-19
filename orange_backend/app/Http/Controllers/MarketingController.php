<?php

namespace App\Http\Controllers;

use App\Models\Users;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Marketing staff surface (Admin::TYPE_MARKETING).
 *
 * Read-only view of client growth: totals, new-client counts over time,
 * signup method / platform / gender / location breakdowns, and a basic
 * client list. Deliberately reduced data — no email, phone, wallet,
 * photos, identity strings, or any edit/block/moderation action. The
 * `marketing` middleware guards these routes; every other admin route
 * stays behind the `admin` middleware (user_type 1).
 */
class MarketingController extends Controller
{
    /** Flutter LoginType enum (auth_screen_view_model.dart). 4 = phone/email password account in current data. */
    public static function loginTypeLabel($value): string
    {
        return match ((string) ($value ?? '')) {
            '1' => 'Google',
            '2' => 'Apple',
            '3' => 'Facebook',
            '4' => 'Email / Phone',
            'phone' => 'Phone',
            '' => 'Not recorded',
            default => 'Other',
        };
    }

    /** Flutter sends device_type 1 = Android (Urls.aOne), 2 = iOS (Urls.aTwo). */
    public static function deviceLabel($value): string
    {
        return match ((string) ($value ?? '')) {
            '1' => 'Android',
            '2' => 'iOS',
            '' => 'Not recorded',
            default => 'Other',
        };
    }

    public static function genderLabel($value): string
    {
        return match ((string) ($value ?? '')) {
            '1' => 'Male',
            '2' => 'Female',
            '' => 'Not recorded',
            default => 'Other',
        };
    }

    private function realClients()
    {
        return Users::query()->where('is_fake', 0);
    }

    public function dashboard(Request $request)
    {
        $now = Carbon::now('Africa/Kampala');
        $hasCreatedAt = Schema::hasColumn('users', 'created_at');

        $base = $this->realClients();
        $dated = (clone $base)->whereNotNull('created_at');

        $countSince = fn ($days) => $hasCreatedAt
            ? (clone $dated)->where('created_at', '>=', $now->copy()->subDays($days))->count()
            : 0;
        $countBetween = fn ($from, $to) => $hasCreatedAt
            ? (clone $dated)->whereBetween('created_at', [$from, $to])->count()
            : 0;

        $total = (clone $base)->count();
        $undated = $hasCreatedAt ? (clone $base)->whereNull('created_at')->count() : $total;

        // Last 14 days (including today), EAT calendar days, oldest first.
        $daily = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $daily[] = [
                'date' => $day->toDateString(),
                'label' => $day->format('D d M'),
                'count' => $hasCreatedAt
                    ? (clone $dated)->whereDate('created_at', $day->toDateString())->count()
                    : 0,
            ];
        }

        $byGroup = function (string $column, int $limit = 8) {
            $rows = (clone $this->realClients())
                ->selectRaw("COALESCE(NULLIF(TRIM(CAST({$column} AS CHAR)), ''), 'Not recorded') as label, COUNT(*) as total")
                ->groupByRaw("COALESCE(NULLIF(TRIM(CAST({$column} AS CHAR)), ''), 'Not recorded')")
                ->orderByDesc('total')
                ->limit($limit)
                ->get();
            return $rows->map(fn ($r) => ['label' => (string) $r->label, 'total' => (int) $r->total]);
        };

        $loginTypes = [
            '1' => 'Google', '2' => 'Apple', '3' => 'Facebook',
            '4' => 'Email / Phone', 'phone' => 'Phone', '' => 'Not recorded',
        ];
        $signupMethods = [];
        foreach ($loginTypes as $key => $label) {
            $signupMethods[] = [
                'label' => $label,
                'total' => (clone $base)->where('login_type', $key)->count(),
            ];
        }
        $signupMethods = array_values(array_filter($signupMethods, fn ($r) => $r['total'] > 0));
        usort($signupMethods, fn ($a, $b) => $b['total'] <=> $a['total']);

        $deviceTypes = [];
        foreach (['1' => 'Android', '2' => 'iOS', '' => 'Not recorded'] as $key => $label) {
            $deviceTypes[] = ['label' => $label, 'total' => (clone $base)->where('device_type', $key)->count()];
        }
        $deviceTypes = array_values(array_filter($deviceTypes, fn ($r) => $r['total'] > 0));

        $genders = [
            'label' => [
                'Male' => (clone $base)->where('gender', 1)->count(),
                'Female' => (clone $base)->where('gender', 2)->count(),
                'Not recorded' => (clone $base)->where(fn ($q) => $q->whereNull('gender')->orWhere('gender', ''))->count(),
            ],
        ];

        return view('marketing.dashboard', [
            'totalClients' => $total,
            'undatedClients' => $undated,
            'newToday' => $countBetween($now->copy()->startOfDay(), $now->copy()->endOfDay()),
            'newLast7' => $countSince(7),
            'newPrior7' => $countBetween($now->copy()->subDays(14), $now->copy()->subDays(8)->endOfDay()),
            'newLast30' => $countSince(30),
            'newPrior30' => $countBetween($now->copy()->subDays(60), $now->copy()->subDays(31)->endOfDay()),
            'withPhoto' => Schema::hasTable('images')
                ? \Illuminate\Support\Facades\DB::table('images')
                    ->join('users', 'users.id', '=', 'images.user_id')
                    ->where('users.is_fake', 0)->distinct()->count('images.user_id')
                : 0,
            'verifiedClients' => (clone $base)->where('is_verified', 2)->count(),
            'daily' => $daily,
            'signupMethods' => $signupMethods,
            'deviceTypes' => $deviceTypes,
            'genders' => $genders['label'],
            'countries' => $byGroup('country'),
            'cities' => $byGroup('city'),
        ]);
    }

    public function clients(Request $request)
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'signup' => 'nullable|in:all,1,2,3,4,phone',
            'gender' => 'nullable|in:all,1,2',
            'country' => 'nullable|string|max:100',
        ]);

        $query = $this->realClients()
            ->select(['id', 'fullname', 'username', 'gender', 'country', 'city', 'login_type', 'device_type', 'created_at'])
            ->withCount('images');

        if ($search = trim($filter['q'] ?? '')) {
            $query->where(function ($q) use ($search) {
                $q->where('fullname', 'like', '%'.$search.'%')
                  ->orWhere('username', 'like', '%'.$search.'%');
                if (ctype_digit($search)) $q->orWhere('id', (int) $search);
            });
        }
        if (!empty($filter['signup']) && $filter['signup'] !== 'all') {
            $query->where('login_type', $filter['signup']);
        }
        if (!empty($filter['gender']) && $filter['gender'] !== 'all') {
            $query->where('gender', $filter['gender']);
        }
        if (!empty($filter['country'])) {
            $query->where('country', 'like', '%'.trim($filter['country']).'%');
        }

        $countries = (clone $this->realClients())
            ->whereNotNull('country')->where('country', '!=', '')
            ->selectRaw('country, COUNT(*) as total')
            ->groupBy('country')->orderByDesc('total')->limit(50)->get()
            ->map(fn ($r) => ['label' => (string) $r->country, 'total' => (int) $r->total]);

        return view('marketing.clients', [
            'clients' => $query->orderByDesc('id')->paginate(25)->withQueryString(),
            'filter' => $filter,
            'countries' => $countries,
            'totalClients' => (clone $this->realClients())->count(),
        ]);
    }
}
