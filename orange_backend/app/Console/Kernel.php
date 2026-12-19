<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('reservations:expire-unpaid')->everyFiveMinutes()->withoutOverlapping(10);
        $schedule->command('accounts:cleanup')->everyFiveMinutes()->withoutOverlapping(10);
        $schedule->command('chat:expire-private')->everyMinute()->withoutOverlapping();
        $schedule->command('sanctum:prune-expired --hours=24')->daily()->withoutOverlapping();
        $schedule->command('earnings:approve-services')->everyMinute()->withoutOverlapping(10);
        $schedule->command('live:expire')->everyMinute()->withoutOverlapping();
        $schedule->command('payments:obpay-inbox')->everyMinute()->withoutOverlapping(3);
        $schedule->command('payments:reconcile')->everyTenMinutes()->withoutOverlapping(10);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
