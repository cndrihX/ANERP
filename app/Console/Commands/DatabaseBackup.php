<?php
namespace App\Console\Commands;
use App\Services\DatabaseBackupService;
use App\Services\ApplianceTaskRunLogger;
use Illuminate\Console\Command;
use Throwable;
final class DatabaseBackup extends Command
{
    protected $signature = 'anerp:database-backup {--reason=scheduled nightly backup}';
    protected $description = 'Create and verify a private PostgreSQL custom-format backup.';
    public function handle(DatabaseBackupService $backups, ApplianceTaskRunLogger $runs): int
    {
        $runId = null;
        try { $runId = $runs->start('database-backup', ['reason' => (string) $this->option('reason')]); } catch (Throwable $loggingException) { report($loggingException); }
        try {
            $backup = $backups->backup((string) $this->option('reason'));
            $this->info('Verified PostgreSQL backup created: ' . $backup['filename']);
            $this->line('Size: ' . number_format($backup['size']) . ' bytes');
            if ($runId !== null) { try { $runs->succeeded($runId, ['filename' => $backup['filename'], 'size' => $backup['size']]); } catch (Throwable $loggingException) { report($loggingException); } }
            return self::SUCCESS;
        } catch (Throwable $exception) {
            if ($runId !== null) { try { $runs->failed($runId, $exception); } catch (Throwable $loggingException) { report($loggingException); } }
            report($exception);
            $this->error('Database backup failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
