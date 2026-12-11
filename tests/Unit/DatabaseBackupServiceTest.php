<?php

namespace Tests\Unit;

use App\Services\DatabaseBackupService;
use RuntimeException;
use Tests\TestCase;

final class DatabaseBackupServiceTest extends TestCase
{
    public function test_restore_rejects_an_unverified_archive_before_creating_a_safety_backup(): void
    {
        $service = app(DatabaseBackupService::class);
        $filename = 'anerp-db-test-' . bin2hex(random_bytes(4)) . '.dump';
        $path = $service->directory() . DIRECTORY_SEPARATOR . $filename;

        self::assertNotFalse(file_put_contents($path, str_repeat('x', 32)));

        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('The selected database backup failed PostgreSQL archive verification.');
            $service->restore($filename);
        } finally {
            if (is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
    }
}
