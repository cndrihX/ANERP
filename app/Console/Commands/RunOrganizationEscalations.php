<?php

namespace App\Console\Commands;

use App\Services\OrganizationEscalationRunner;
use Illuminate\Console\Command;

final class RunOrganizationEscalations extends Command
{
    protected $signature = 'anerp:organization-escalations {--limit=100}';
    protected $description = 'Execute due organization-configured approval escalation routes.';

    public function handle(OrganizationEscalationRunner $runner): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if ($limit === false || $limit < 1 || $limit > 500) {
            $this->error('The limit must be an integer between 1 and 500.');
            return self::INVALID;
        }

        $sent = $runner->run($limit);
        $this->info("Organization escalation notifications created: {$sent}");
        return self::SUCCESS;
    }
}
