<?php

namespace App\Http\Controllers;

use App\Models\AdminActivityLog;
use Illuminate\Http\Request;

/**
 * Admin activity audit log viewer.
 *
 * All routes are protected by the checkLogin + admin middleware group (session
 * based, single admin row) — consistent with the rest of the admin panel.
 */
class AdminActivityLogController extends Controller
{
    /**
     * Paginated list with optional ?action and ?search filters.
     */
    public function index(Request $request)
    {
        $query = AdminActivityLog::query();

        $action = $request->query('action');
        if (!empty($action)) {
            $query->where('action', 'like', '%' . $action . '%');
        }

        $search = $request->query('search');
        if (!empty($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', '%' . $search . '%')
                  ->orWhere('admin_user', 'like', '%' . $search . '%')
                  ->orWhere('target_type', 'like', '%' . $search . '%')
                  ->orWhere('target_id', 'like', '%' . $search . '%');
            });
        }

        $logs = $query->orderByDesc('id')->paginate(50);

        return view('adminActivityLog.index', [
            'logs'   => $logs,
            'filter' => [
                'action' => $action ?? '',
                'search' => $search ?? '',
            ],
        ]);
    }

    /**
     * Delete an old log entry (admin only).
     */
    public function destroy($id)
    {
        $log = AdminActivityLog::find($id);
        if (!$log) {
            return response()->json(['status' => false, 'message' => 'Log entry not found'], 404);
        }

        $log->delete();

        return response()->json(['status' => true, 'message' => 'Log entry deleted successfully.']);
    }
}
