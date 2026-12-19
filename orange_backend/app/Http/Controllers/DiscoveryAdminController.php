<?php

namespace App\Http\Controllers;

use App\Models\Users;
use App\Services\DiscoveryReplay;
use Illuminate\Http\Request;

class DiscoveryAdminController extends Controller
{
    public function preview(Request $request, int $id)
    {
        abort_unless(DiscoveryReplay::canManage(), 403);
        $viewer = Users::findOrFail($id);
        abort_unless(DiscoveryReplay::eligibleViewer($viewer), 409, 'This account is not eligible for discovery.');
        $preview = DiscoveryReplay::preview($viewer);
        return $request->expectsJson() ? response()->json($preview)
            : view('discovery-preview', compact('id', 'preview'));
    }

    public function reset(Request $request, int $id)
    {
        abort_unless(DiscoveryReplay::canManage(), 403);
        $input = $request->validate([
            'reason'=>'required|in:user_requested,authorized_support',
            'request_id'=>'required|uuid',
            'preview_token'=>'required|string|max:2048',
            'confirmed'=>'required|accepted',
        ]);
        $receipt = DiscoveryReplay::confirm($id, $input);
        return $request->expectsJson() ? response()->json($receipt)
            : redirect()->route('discovery.preview', $id)->with('discovery_receipt', $receipt);
    }
}
