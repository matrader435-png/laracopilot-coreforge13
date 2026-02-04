<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Core\Services\Credit\CreditService;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Expire Credits Job
 * 
 * PURPOSE: Scheduled task to expire credits past their 5-year validity
 * 
 * SCHEDULE: Daily at 2:00 AM
 * 
 * PROCESS:
 * 1. Find credits with expires_on < today and status = 'valid'
 * 2. Update status to 'expired'
 * 3. Audit log each expiry
 * 4. Send summary report
 * 
 * CRITICAL:
 * - Expired credits remain in ledger (immutable)
 * - Status change is the ONLY allowed update to ledger
 * - All operations logged
 * 
 * USAGE:
 * - Scheduled: php artisan schedule:run (in cron)
 * - Manual: php artisan credits:expire
 */
class ExpireCreditsJob extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'credits:expire';

    /**
     * The console command description.
     */
    protected $description = 'Expire credits that have passed their 5-year validity period';

    private CreditService $creditService;

    /**
     * Create a new command instance.
     */
    public function __construct(CreditService $creditService)
    {
        parent::__construct();
        $this->creditService = $creditService;
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Starting credit expiry job...');
        Log::info('Credit expiry job started');

        try {
            // Get system user for audit (or create if doesn't exist)
            $systemUser = $this->getSystemUser();

            // Expire credits
            $expiredCount = $this->creditService->expireCredits($systemUser);

            // Output results
            $this->info("Credit expiry job completed. {$expiredCount} credits expired.");
            Log::info("Credit expiry job completed", ['expired_count' => $expiredCount]);

            // Send notification if credits were expired (optional)
            if ($expiredCount > 0) {
                $this->notifyAdministrators($expiredCount);
            }

            return 0; // Success
        } catch (\Exception $e) {
            $this->error("Credit expiry job failed: {$e->getMessage()}");
            Log::error("Credit expiry job failed", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return 1; // Failure
        }
    }

    /**
     * Get or create system user for automated operations
     */
    private function getSystemUser(): User
    {
        // Look for existing system user
        $systemUser = User::where('email', 'system@tcpd.gov.pk')
            ->where('role_id', function ($query) {
                $query->select('id')
                    ->from('roles')
                    ->where('code', 'SADM')
                    ->limit(1);
            })
            ->first();

        if ($systemUser) {
            return $systemUser;
        }

        // Create system user if doesn't exist (first run)
        $this->warn('System user not found. Creating system user for automated operations.');

        $sadmRole = \App\Models\Role::where('code', 'SADM')->first();
        if (!$sadmRole) {
            throw new \RuntimeException('SADM role not found. Cannot create system user.');
        }

        $systemUser = User::create([
            'username' => 'system',
            'email' => 'system@tcpd.gov.pk',
            'password' => bcrypt(bin2hex(random_bytes(32))), // Random secure password (not for login)
            'full_name' => 'System Automated User',
            'role_id' => $sadmRole->id,
            'is_active' => true
        ]);

        $this->info('System user created successfully.');
        Log::info('System user created', ['user_id' => $systemUser->id]);

        return $systemUser;
    }

    /**
     * Notify administrators of expired credits
     */
    private function notifyAdministrators(int $expiredCount): void
    {
        // This would typically send email/notification
        // For now, just log
        Log::info('Credit expiry notification', [
            'expired_count' => $expiredCount,
            'date' => now()->toDateString()
        ]);

        $this->info("Notification: {$expiredCount} credits expired today.");
    }
}