<?php

namespace App\Console\Commands;

use App\Services\CompanyNotificationService;
use Illuminate\Console\Command;

final class RetryCompanyNotificationDeliveries extends Command
{
    protected $signature = 'anerp:notifications-retry {--limit=100}';
    protected $description = 'Retry due company notification email and SMS delivery attempts.';

    public function handle(CompanyNotificationService $notifications): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 500) {
            $this->error('The limit must be an integer between 1 and 500.');
            return self::INVALID;
        }

        $attempts = $notifications->retryDueDeliveries($limit);
        $this->info("Notification delivery attempts processed: {$attempts}");
        return self::SUCCESS;
    }
}
