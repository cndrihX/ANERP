<?php
namespace App\Console\Commands;
use App\Services\DatabaseBackupService;
use Illuminate\Console\Command;
use Throwable;
final class DatabaseBackup extends Command
{
    protected $signature = 'anerp:database-backup {--reason=scheduled nightly backup}';
    protected $description = 'Create and verify a private PostgreSQL custom-format backup.';
    public function handle(DatabaseBackupService $backups): int
    {
        try {
            $backup = $backups->backup((string) $this->option('reason'));
            $this->info('Verified PostgreSQL backup created: ' . $backup['filename']);
            $this->line('Size: ' . number_format($backup['size']) . ' bytes');
            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Database backup failed: ' . $exception->getMessage());
            return self::FAILURE;
        }
    }
}
