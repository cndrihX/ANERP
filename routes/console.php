<?php
use Illuminate\Support\Facades\Schedule;

Schedule::call(static function (): void {
    $path = storage_path('app/anerp-scheduler-heartbeat');
    $temporary = $path . '.tmp';
    $written = file_put_contents($temporary, now()->toIso8601String(), LOCK_EX);
    if ($written === false || !rename($temporary, $path)) {
        @unlink($temporary);
        throw new RuntimeException('Unable to write the ANERP scheduler heartbeat.');
    }
    @chmod($path, 0600);
})->everyMinute()->name('anerp:scheduler-heartbeat');

/*
 * Appliance schedule. The scheduler runs in its own Compose service.
 * Maintenance is ordered after backup and refuses to run without a
 * verified backup created on the current Papua New Guinea business date.
 */
Schedule::command('anerp:notifications-retry --limit=100')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->appendOutputTo(storage_path('logs/anerp-notifications.log'));

Schedule::command('anerp:organization-escalations --limit=100')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->appendOutputTo(storage_path('logs/anerp-escalations.log'));

Schedule::command('anerp:database-backup --reason="midnight scheduled backup"')
    ->dailyAt('00:00')
    ->timezone('Pacific/Port_Moresby')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/anerp-scheduler.log'));

Schedule::command('anerp:database-maintenance')
    ->dailyAt('00:20')
    ->timezone('Pacific/Port_Moresby')
    ->withoutOverlapping(180)
    ->appendOutputTo(storage_path('logs/anerp-scheduler.log'));

Schedule::command('anerp:sandboxes-cleanup --limit=100')
    ->dailyAt('02:00')
    ->timezone('Pacific/Port_Moresby')
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/anerp-sandboxes-cleanup.log'));
