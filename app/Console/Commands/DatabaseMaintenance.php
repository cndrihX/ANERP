<?php
namespace App\Console\Commands;
use App\Services\DatabaseBackupService;
use App\Http\Middleware\CompanyRlsContext;
use App\Services\ApplianceTaskRunLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;
final class DatabaseMaintenance extends Command
{
    protected $signature = 'anerp:database-maintenance';
    protected $description = 'Run nightly PostgreSQL maintenance after a verified same-day backup.';
    public function handle(DatabaseBackupService $backups, ApplianceTaskRunLogger $runs): int
    {
        $runId = null;
        try { $runId = $runs->start('database-maintenance'); } catch (Throwable $loggingException) { report($loggingException); }
        try {
            $latest = $backups->listBackups()[0] ?? null;
            if (!$latest || strtotime($latest['modified_at']) < now()->startOfDay()->timestamp) {
                $this->error('No verified backup exists for today. Database maintenance was skipped.');
                if ($runId !== null) { try { $runs->failed($runId, 'No verified database backup exists for the current PNG business date.'); } catch (Throwable $loggingException) { report($loggingException); } }
                return self::FAILURE;
            }
            $backups->analyze();

            // Database dumps cover the whole OVA, not one tenant. Preserve a
            // dump until the longest retention requested by any company.
            $retention = 30;
            $context = app(CompanyRlsContext::class);
            foreach (DB::table('companies')->where('is_active', true)->orderBy('id')->pluck('id') as $companyId) {
                $settingsRaw = $context->runForCompany(
                    (int) $companyId,
                    null,
                    fn () => DB::table('company_system_settings')
                        ->where('company_id', $companyId)->value('settings')
                );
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
            if ($runId !== null) { try { $runs->succeeded($runId, ['backup' => $latest['filename'], 'retention_days' => $retention, 'expired_backups_removed' => $deleted]); } catch (Throwable $loggingException) { report($loggingException); } }
            return self::SUCCESS;
        } catch (Throwable $exception) {
            if ($runId !== null) { try { $runs->failed($runId, $exception); } catch (Throwable $loggingException) { report($loggingException); } }
            report($exception);
            $this->error('Nightly maintenance failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
