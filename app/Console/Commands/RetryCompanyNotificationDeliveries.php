<?php

namespace App\Console\Commands;

use App\Services\CompanyNotificationService;
use App\Http\Middleware\CompanyRlsContext;
use Illuminate\Support\Facades\DB;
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

        $context = app(CompanyRlsContext::class);
        $companyIds = DB::table('companies')->where('is_active', true)->orderBy('id')->pluck('id');
        $attempts = 0;
        foreach ($companyIds as $companyId) {
            if ($attempts >= $limit) break;
            $attempts += $context->runForCompany(
                (int) $companyId,
                null,
                fn (): int => $notifications->retryDueDeliveries($limit - $attempts)
            );
        }
        $this->info("Notification delivery attempts processed: {$attempts}");
        return self::SUCCESS;
    }
}
