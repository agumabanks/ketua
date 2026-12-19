<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Session;

/**
 * Marketing staff guard.
 *
 * Marketing accounts (Admin::TYPE_MARKETING) may only reach the client
 * growth dashboard + the basic (read-only, reduced) client list. Every
 * other admin route requires the `admin` middleware (user_type 1), so a
 * marketing session is denied there by default. This middleware is the
 * positive allow-list for the two marketing screens.
 */
class EnsureMarketing
{
    public function handle(Request $request, Closure $next)
    {
        if (!Session::get('user_name')) {
            return redirect(route('admin.login'));
        }

        if (!Admin::isMarketingType(Session::get('user_type'))) {
            return response()->json([
                'status'  => false,
                'message' => 'Forbidden: marketing staff privileges required.',
            ], 403);
        }

        return $next($request);
    }
}
