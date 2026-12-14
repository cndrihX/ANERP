<?php

namespace App\Console\Commands;

use App\Services\SandboxExpirationService;
use Illuminate\Console\Command;

final class CleanupExpiredSandboxes extends Command
{
    protected $signature = 'anerp:sandboxes-cleanup {--limit=100 : Maximum sandbox tenants to process}';
    protected $description = 'Expire unpurchased ANERP preview tenants and revoke their access without deleting proposal history.';

    public function handle(SandboxExpirationService $service): int
    {
        $result = $service->expireDue((int) $this->option('limit'));
        $this->info("Expired {$result['expired']} sandbox(s); skipped {$result['skipped']} protected or changed sandbox(s).");

        return self::SUCCESS;
    }
}
