<?php
namespace App\Console\Commands;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;
final class DatabaseMaintenance extends Command
{
    protected $signature = 'anerp:database-maintenance';
    protected $description = 'Run nightly PostgreSQL maintenance after a verified same-day backup.';
    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $latest = $backups->listBackups()[0] ?? null;
            if (!$latest || strtotime($latest['modified_at']) < now()->startOfDay()->timestamp) {
                $this->error('No verified backup exists for today. Database maintenance was skipped.');
                return self::FAILURE;
            }
            $backups->analyze();

            // Database dumps cover the whole OVA, not one tenant. Preserve a
            // dump until the longest retention requested by any company.
            $retention = 30;
            foreach (DB::table('company_system_settings')->pluck('settings') as $settingsRaw) {
                $settings = is_array($settingsRaw)
                    ? $settingsRaw
                    : (json_decode((string) $settingsRaw, true) ?: []);
                $candidate = filter_var(
                    $settings['backup']['retention_days'] ?? null,
                    FILTER_VALIDATE_INT
                );
                if ($candidate !== false && $candidate !== null && $candidate >= 1 && $candidate <= 365) {
                    $retention = max($retention, $candidate);
                }
            }

            $deleted = $backups->prune($retention);
            $this->info('Nightly maintenance completed after backup ' . $latest['filename'] . '.');
            $this->line('Global retention: ' . $retention . ' days (maximum configured company retention).');
            $this->line('Expired backups removed: ' . $deleted);
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Nightly maintenance failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
