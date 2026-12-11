<?php

namespace App\Console\Commands;

use App\Services\LicenseClient;
use Illuminate\Console\Command;

class AnERPCheckLicense extends Command
{
    protected $signature = 'anerp:license-status {--online : Force central validation now}';
    protected $description = 'Check the signed ANERP company subscription and its current validation state.';

    public function handle(LicenseClient $license): int
    {
        $result = $this->option('online') ? $license->forceValidate() : $license->status();
        if (!$result['active']) {
            $this->error($result['reason'] ?? 'Licence inactive.');
            return self::FAILURE;
        }

        $claims = $result['claims'];
        $this->info('ANERP company subscription is active.');
        $this->line('Company: ' . $claims['companyName']);
        $this->line('Plan: ' . $claims['planName']);
        $this->line('Expires: ' . $claims['licenseExpiresAt']);
        if (!empty($result['offline'])) $this->warn($result['reason']);
        return self::SUCCESS;
    }
}
