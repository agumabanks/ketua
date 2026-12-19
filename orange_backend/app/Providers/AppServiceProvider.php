<?php

namespace App\Providers;

use App\Models\DataDeletionRequest;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // K20: share the pending data-deletion count with the admin sidebar on
        // every page so the compliance queue is visible wherever an admin is,
        // not just on the dashboard. Guarded so a missing table (fresh install,
        // migrations not yet run) never breaks page rendering.
        View::composer('include.app', function ($view) {
            $count = 0;
            try {
                if (Schema::hasTable('data_deletion_requests')) {
                    $count = DataDeletionRequest::where('status', 'pending')->count();
                }
            } catch (\Throwable $e) {
                $count = 0;
            }
            $view->with('pendingDeletions', $count);
            $view->with('adminQueues', (int) session('user_type') === 3
                ? ['applications' => 0, 'withdrawals' => 0, 'payments' => 0, 'deletions' => 0]
                : \App\Http\Controllers\AdminWorkspaceController::queues());
        });
    }
}
