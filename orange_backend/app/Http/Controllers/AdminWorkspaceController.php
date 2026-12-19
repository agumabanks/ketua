<?php

namespace App\Http\Controllers;

use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

class AdminWorkspaceController extends Controller
{
    public static function queues(): array
    {
        $count = fn ($table, $column, $value) => Schema::hasTable($table) ? DB::table($table)->where($column, $value)->count() : 0;
        return [
            'applications' => Schema::hasTable('earner_services') ? DB::table('earner_services')->where('status','pending')->distinct()->count('user_id') : $count('earner_accounts', 'status', 'pending'),
            'withdrawals' => $count('earning_withdrawals', 'status', 'requested'),
            'payments' => $count('earning_withdrawals', 'status', 'approved'),
            'deletions' => $count('data_deletion_requests', 'status', 'pending'),
        ];
    }

    public function index()
    {
        return view('index', [
            'queue' => self::queues(),
            'totalUsers' => Users::count(),
            'blockedUsers' => Users::where('is_block', 1)->count(),
            'verifiedUsers' => Users::where('is_verified', 2)->count(),
            'totalPosts' => Schema::hasTable('posts') ? DB::table('posts')->count() : 0,
            'recentUsers' => Users::with('images')->orderByDesc('id')->limit(6)->get(),
        ]);
    }

    public function users(Request $request)
    {
        $filter = $request->validate([
            'q' => 'nullable|string|max:100',
            'status' => 'nullable|in:all,active,blocked,verified',
            'type' => 'nullable|in:all,real,demo,hosts',
        ]);
        $query = Users::with('images');
        if ($search = trim($filter['q'] ?? '')) {
            $query->where(function ($query) use ($search) {
                $query->where('fullname', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
                if (ctype_digit($search)) $query->orWhere('id', (int)$search);
            });
        }
        match ($filter['status'] ?? 'all') {
            'active' => $query->where('is_block', 0),
            'blocked' => $query->where('is_block', 1),
            'verified' => $query->where('is_verified', 2),
            default => null,
        };
        match ($filter['type'] ?? 'all') {
            'real' => $query->where('is_fake', 0),
            'demo' => $query->where('is_fake', 1),
            'hosts' => $query->where('can_go_live', 2),
            default => null,
        };
        return view('users', [
            'users' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
            'filter' => $filter,
            'counts' => [
                'all' => Users::count(), 'active' => Users::where('is_block', 0)->count(),
                'blocked' => Users::where('is_block', 1)->count(), 'verified' => Users::where('is_verified', 2)->count(),
            ],
        ]);
    }
}
