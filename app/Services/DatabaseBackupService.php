<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

final class DatabaseBackupService
{
    public function directory(): string
    {
        $directory = storage_path('app/private/backups');
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create private database backup storage.');
        }
        @chmod($directory, 0700);
        return $directory;
    }

    private function connection(): array
    {
        $name = (string) config('database.default');
        $connection = (array) config('database.connections.' . $name, []);
        if (($connection['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('Database maintenance currently supports the OVA PostgreSQL 17 database only.');
        }
        return $connection;
    }

    private function environment(array $connection): array
    {
        return [
            'PGPASSWORD' => (string) ($connection['password'] ?? ''),
            'PGSSLMODE' => (string) ($connection['sslmode'] ?? 'prefer'),
        ];
    }

    private function connectionArguments(array $connection): array
    {
        $args = [];
        if (!empty($connection['host'])) array_push($args, '--host', (string) $connection['host']);
        if (!empty($connection['port'])) array_push($args, '--port', (string) $connection['port']);
        if (!empty($connection['username'])) array_push($args, '--username', (string) $connection['username']);
        return $args;
    }

    private function databaseName(array $connection): string
    {
        $name = trim((string) ($connection['database'] ?? ''));
        if ($name === '') throw new RuntimeException('The PostgreSQL database name is not configured.');
        return $name;
    }

    public function backup(string $reason = 'manual'): array
    {
        $connection = $this->connection();
        $filename = 'anerp-db-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(6)) . '.dump';
        $path = $this->directory() . DIRECTORY_SEPARATOR . $filename;
        $handle = fopen($path, 'xb');
        if ($handle === false) throw new RuntimeException('Unable to create the database backup file.');

        $command = array_merge(
            ['pg_dump', '--no-password', '--format=custom', '--compress=6', '--no-owner', '--no-acl'],
            $this->connectionArguments($connection),
            ['--dbname', $this->databaseName($connection)]
        );
        $process = new Process($command, base_path(), $this->environment($connection));
        $process->setTimeout(7200);
        $stderr = '';

        try {
            $process->run(function (string $type, string $buffer) use ($handle, &$stderr): void {
                if ($type === Process::OUT) {
                    if (fwrite($handle, $buffer) === false) throw new RuntimeException('Failed writing database backup data.');
                } else {
                    $stderr = substr($stderr . $buffer, -12000);
                }
            });
            fflush($handle);
            fclose($handle);

            if (!$process->isSuccessful() || !is_file($path) || filesize($path) < 64) {
                @unlink($path);
                throw new RuntimeException('pg_dump failed: ' . trim($stderr ?: $process->getErrorOutput()));
            }

            $verify = new Process(array_merge(['pg_restore', '--list'], [$path]), base_path(), $this->environment($connection));
            $verify->setTimeout(180);
            $verify->run();
            if (!$verify->isSuccessful()) {
                @unlink($path);
                throw new RuntimeException('The generated database backup did not pass pg_restore verification.');
            }

            @chmod($path, 0600);
            return [
                'filename' => $filename,
                'path' => $path,
                'size' => filesize($path),
                'reason' => $reason,
                'created_at' => now()->toIso8601String(),
            ];
        } catch (Throwable $exception) {
            if (is_resource($handle)) fclose($handle);
            @unlink($path);
            throw $exception;
        }
    }

    private function isValidBackupFile(string $path): bool
    {
        if (!is_file($path) || is_link($path) || !is_readable($path) || (filesize($path) ?: 0) < 64) {
            return false;
        }

        try {
            $verify = new Process(['pg_restore', '--list', $path], base_path());
            $verify->setTimeout(60);
            $verify->run();
            return $verify->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }

    public function listBackups(): array
    {
        $files = glob($this->directory() . DIRECTORY_SEPARATOR . 'anerp-db-*.dump') ?: [];
        $items = [];
        foreach ($files as $path) {
            if (!$this->isValidBackupFile($path)) continue;
            $items[] = [
                'filename' => basename($path),
                'size' => filesize($path) ?: 0,
                'modified_at' => date(DATE_ATOM, filemtime($path) ?: time()),
                'verified' => true,
            ];
        }
        usort($items, static fn (array $a, array $b): int => strcmp($b['modified_at'], $a['modified_at']));
        return $items;
    }

    public function restore(string $filename): array
    {
        if (basename($filename) !== $filename || !preg_match('/^anerp-db-[a-zA-Z0-9-]+\.dump$/', $filename)) {
            throw new RuntimeException('Select a valid ANERP database backup file.');
        }

        $path = $this->directory() . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            throw new RuntimeException('The selected backup does not exist or is not readable.');
        }
        // Never restore a file merely because it appears in a UI listing. Re-verify
        // the PostgreSQL custom archive immediately before taking the safety copy.
        if (!$this->isValidBackupFile($path)) {
            throw new RuntimeException('The selected database backup failed PostgreSQL archive verification.');
        }

        $connection = $this->connection();
        $preRestore = $this->backup('automatic pre-restore safety snapshot');
        $command = array_merge(
            ['pg_restore', '--no-password', '--clean', '--if-exists', '--single-transaction', '--no-owner', '--no-acl', '--exit-on-error'],
            $this->connectionArguments($connection),
            ['--dbname', $this->databaseName($connection), $path]
        );
        $process = new Process($command, base_path(), $this->environment($connection));
        $process->setTimeout(14400);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException(
                'Database restore failed. PostgreSQL rolled back the restore transaction. Safety backup retained: '
                . $preRestore['filename'] . '. ' . substr($process->getErrorOutput(), -6000)
            );
        }

        return ['restored' => $filename, 'safety_backup' => $preRestore['filename']];
    }

    public function repair(): array
    {
        $connection = $this->connection();
        $safety = $this->backup('automatic pre-repair safety snapshot');
        $database = str_replace('"', '""', $this->databaseName($connection));
        $reindex = new Process(array_merge(
            ['psql', '--no-password', '--set', 'ON_ERROR_STOP=1'],
            $this->connectionArguments($connection),
            ['--dbname', $this->databaseName($connection), '--command', 'REINDEX DATABASE "' . $database . '";']
        ), base_path(), $this->environment($connection));
        $reindex->setTimeout(7200);
        $reindex->run();
        if (!$reindex->isSuccessful()) {
            throw new RuntimeException('Database reindex failed. The safety backup was retained: ' . $safety['filename'] . '. ' . substr($reindex->getErrorOutput(), -5000));
        }

        $this->analyze();
        return ['safety_backup' => $safety['filename'], 'message' => 'Database indexes were rebuilt and table statistics refreshed.'];
    }

    public function analyze(): void
    {
        $connection = $this->connection();
        $process = new Process(array_merge(
            ['psql', '--no-password', '--set', 'ON_ERROR_STOP=1'],
            $this->connectionArguments($connection),
            ['--dbname', $this->databaseName($connection), '--command', 'VACUUM (ANALYZE);']
        ), base_path(), $this->environment($connection));
        $process->setTimeout(7200);
        $process->run();
        if (!$process->isSuccessful()) {
            throw new RuntimeException('PostgreSQL VACUUM ANALYZE failed: ' . substr($process->getErrorOutput(), -5000));
        }
    }

    public function prune(int $retentionDays = 30): int
    {
        $threshold = time() - max(1, min(365, $retentionDays)) * 86400;
        $deleted = 0;
        foreach (glob($this->directory() . DIRECTORY_SEPARATOR . 'anerp-db-*.dump') ?: [] as $path) {
            if (is_file($path) && !is_link($path) && (filemtime($path) ?: time()) < $threshold) {
                if (@unlink($path)) $deleted++;
            }
        }
        return $deleted;
    }
}
