<?php
use Illuminate\Support\Facades\Schedule;

/*
 * Appliance schedule. The scheduler runs in its own Compose service.
 * Maintenance is ordered after backup and refuses to run without a
 * verified backup created on the current Papua New Guinea business date.
 */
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
