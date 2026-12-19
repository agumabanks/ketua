<?php

namespace App\Http\Controllers;

use App\Services\{KetuaPesapal, ObPay};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentRoutingController extends Controller
{
    public static function permitted(Request $request): bool
    {
        $id = (int)$request->session()->get('admin_id');
        return $id > 0 && (int)$request->session()->get('user_type') === 1
            && $request->session()->get('admin_mfa_verified') === true
            && in_array($id, config('payments.admin_ids', []), true);
    }

    private function authorizeChange(Request $request): void
    {
        abort_unless(self::permitted($request), 403);
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('payment_route_changes'), 503);
        if (time() - (int)$request->session()->get('admin_mfa_at') > 600) {
            throw ValidationException::withMessages(['provider'=>'Sign in again with MFA before changing payment settings.']);
        }
    }

    public function check(Request $request, ObPay $obpay)
    {
        $this->authorizeChange($request);
        try {
            $obpay->ping(true);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['provider'=>'ObPay merchant verification failed. Check the server configuration.']);
        }
        return back()->with('success','ObPay merchant verified. No charge was made.');
    }

    public function update(Request $request, ObPay $obpay, KetuaPesapal $pesapal)
    {
        $this->authorizeChange($request);
        $data = $request->validate([
            'provider'=>'required|in:paused,obpay,pesapal',
            'version'=>'required|integer|min:1',
            'reason'=>'required|string|min:5|max:255',
            'confirmed'=>'accepted',
        ]);
        if ($data['provider'] === 'obpay') {
            if (!$obpay->ready()) throw ValidationException::withMessages(['provider'=>'Complete all ObPay readiness checks first.']);
            $this->check($request, $obpay);
        }
        if ($data['provider'] === 'pesapal' && !$pesapal->configured()) {
            throw ValidationException::withMessages(['provider'=>'Pesapal credentials are unavailable.']);
        }
        DB::transaction(function () use ($data,$request) {
            $routing = DB::table('payment_routing')->where('id', 1)->lockForUpdate()->first();
            if (!$routing || (int)$routing->version !== (int)$data['version'] || $routing->provider === $data['provider']) {
                throw ValidationException::withMessages(['provider'=>'Refresh and select a different route.']);
            }
            $next = (int)$routing->version + 1;
            DB::table('payment_routing')->where('id', 1)->update([
                'provider'=>$data['provider'], 'version'=>$next, 'updated_at'=>now(),
            ]);
            DB::table('payment_route_changes')->insert([
                'admin_id'=>$request->session()->get('admin_id'), 'previous_provider'=>$routing->provider,
                'provider'=>$data['provider'], 'version'=>$next, 'reason'=>$data['reason'], 'created_at'=>now(),
            ]);
        });
        return back()->with('success','New top-up routing changed. Existing orders retain their providers.');
    }
}
