<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        /**
         * CRITICAL: Credit Expiry Job
         * 
         * SCHEDULE: Daily at 2:00 AM
         * PURPOSE: Expire credits that have passed their 5-year validity
         * 
         * PROCESS:
         * 1. Find credits with expires_on < today and status = 'valid'
         * 2. Update status to 'expired'
         * 3. Audit log each expiry
         * 
         * IMMUTABILITY: Expired credits remain in ledger (no deletion)
         */
        $schedule->command('credits:expire')
            ->dailyAt('02:00')
            ->timezone('Asia/Karachi')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        // Additional scheduled tasks can be added here
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}