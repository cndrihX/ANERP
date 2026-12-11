<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use App\Services\ApplianceTaskRunLogger;
use App\Services\LicenseClient;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Throwable;

final class CompanySystemOperationsController extends Controller
{
    private function company(Request $request, string $permission): object
    {
        CompanyAuthorizer::requirePermission($request, 'crud.company.system-settings.read');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        CompanyAuthorizer::requirePermission($request, $permission);
        return $request->attributes->get('activeCompany');
    }

    private function audit(object $company, Request $request, string $event, array $details = []): void
    {
        DB::table('audit_events')->insert([
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => 'system_operations',
            'auditable_id' => null,
            'before_data' => null,
            'after_data' => json_encode($details, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }

    public function backup(Request $request, DatabaseBackupService $backups)
    {
        $company = $this->company($request, 'system.backup.run');
        try {
            $result = $backups->backup('manual company administrator backup');
            $this->audit($company, $request, 'MANUAL DATABASE BACKUP CREATED', [
                'filename' => $result['filename'], 'size' => $result['size'],
            ]);
            return back()->with('status', 'Verified database backup created: ' . $result['filename']);
        } catch (Throwable $exception) {
            report($exception);
            return back()->withErrors(['database' => 'Database backup failed: ' . $exception->getMessage()]);
        }
    }

    public function restore(Request $request, DatabaseBackupService $backups)
    {
        $company = $this->company($request, 'system.database.restore');
        $data = $request->validate([
            'backup' => ['required', 'string', 'max:180'],
            'confirmation' => ['required', 'string', 'max:180'],
        ]);
        abort_unless(hash_equals('RESTORE ' . $company->name, $data['confirmation']), 422,
            'Type RESTORE followed by the exact company name to confirm this destructive operation.');

        try {
            $result = $backups->restore($data['backup']);
            $this->audit($company, $request, 'DATABASE RESTORE COMPLETED', [
                'restored_backup' => $result['restored'], 'pre_restore_safety_backup' => $result['safety_backup'],
            ]);
            return back()->with('status', 'Database restored from ' . $result['restored'] . '. Safety snapshot retained: ' . $result['safety_backup']);
        } catch (Throwable $exception) {
            report($exception);
            $this->audit($company, $request, 'DATABASE RESTORE FAILED', ['backup' => $data['backup'], 'error' => mb_substr($exception->getMessage(), 0, 1500)]);
            return back()->withErrors(['database' => 'Restore did not complete: ' . $exception->getMessage()]);
        }
    }

    public function repair(Request $request, DatabaseBackupService $backups)
    {
        $company = $this->company($request, 'system.database.repair');
        $data = $request->validate(['confirmation' => ['required', 'string', 'max:180']]);
        abort_unless(hash_equals('REPAIR ' . $company->name, $data['confirmation']), 422,
            'Type REPAIR followed by the exact company name to confirm database reindexing.');

        try {
            $result = $backups->repair();
            $this->audit($company, $request, 'DATABASE REPAIR COMPLETED', ['safety_backup' => $result['safety_backup']]);
            return back()->with('status', $result['message'] . ' Safety snapshot retained: ' . $result['safety_backup']);
        } catch (Throwable $exception) {
            report($exception);
            $this->audit($company, $request, 'DATABASE REPAIR FAILED', ['error' => mb_substr($exception->getMessage(), 0, 1500)]);
            return back()->withErrors(['database' => 'Database repair failed: ' . $exception->getMessage()]);
        }
    }

    public function clearCache(Request $request)
    {
        $company = $this->company($request, 'system.cache.clear');
        try {
            Artisan::call('optimize:clear');
            $output = trim(Artisan::output());
            $this->audit($company, $request, 'APPLICATION CACHE CLEARED');
            return back()->with('status', 'Application cache, route, config, event and compiled-view caches cleared. ' . $output);
        } catch (Throwable $exception) {
            report($exception);
            return back()->withErrors(['cache' => 'Cache clearing failed: ' . $exception->getMessage()]);
        }
    }

    public function ping(Request $request)
    {
        $company = $this->company($request, 'system.network.diagnostics');
        $data = $request->validate([
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?)(?:\\.(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?))*$/'],
        ]);
        $host = $data['host'];

        try {
            $dns = new Process(['getent', 'ahosts', $host]);
            $dns->setTimeout(8);
            $dns->run();
            if (!$dns->isSuccessful()) {
                return back()->withErrors(['ping' => 'DNS lookup failed for ' . $host . '.']);
            }

            $process = new Process(['ping', '-c', '3', '-W', '2', '--', $host]);
            $process->setTimeout(12);
            $process->run();
            $output = substr(trim($process->getOutput() . "\n" . $process->getErrorOutput()), 0, 3000);
            $this->audit($company, $request, 'SYSTEM NETWORK PING', [
                'host' => $host, 'success' => $process->isSuccessful(),
            ]);
            if (!$process->isSuccessful()) {
                return back()->withErrors(['ping' => 'Ping did not receive successful replies from ' . $host . '.'])->with('ping_output', $output);
            }
            return back()->with('status', 'Ping completed for ' . $host . '.')->with('ping_output', $output);
        } catch (Throwable $exception) {
            report($exception);
            return back()->withErrors(['ping' => 'Ping utility failed: ' . $exception->getMessage()]);
        }
    }

    public function revalidateLicense(Request $request, LicenseClient $license)
    {
        $company = $this->company($request, 'system.license.revalidate');
        $result = $license->forceValidate();
        $claims = $result['claims'] ?? null;

        $this->audit($company, $request, 'CENTRAL COMPANY LICENCE REVALIDATION', [
            'active' => (bool) ($result['active'] ?? false),
            'offline' => (bool) ($result['offline'] ?? false),
            'reason' => mb_substr((string) ($result['reason'] ?? ''), 0, 500),
            'expires_at' => is_array($claims) ? ($claims['licenseExpiresAt'] ?? null) : null,
        ]);

        if (empty($result['active']) || !empty($result['offline'])) {
            return back()->withErrors([
                'license' => (string) ($result['reason'] ?? 'Central licence revalidation did not complete.'),
            ]);
        }

        return back()->with('status',
            'The central ANERP licensing service revalidated this OVA installation. Licence expiry: '
            . ($claims['licenseExpiresAt'] ?? 'not returned') . '.');
    }

    public function schedule(Request $request, ApplianceTaskRunLogger $runs)
    {
        $company = $this->company($request, 'system.scheduler.view');
        Artisan::call('schedule:list');
        $heartbeatPath = storage_path('app/anerp-scheduler-heartbeat');
        $heartbeatValue = is_file($heartbeatPath) && !is_link($heartbeatPath) && is_readable($heartbeatPath)
            ? trim((string) file_get_contents($heartbeatPath))
            : '';
        $heartbeatAt = null;
        $heartbeatHealthy = false;
        if ($heartbeatValue !== '') {
            try {
                $parsed = \Illuminate\Support\Carbon::parse($heartbeatValue);
                $heartbeatAt = $parsed->toDateTimeString();
                $heartbeatHealthy = $parsed->greaterThanOrEqualTo(now()->subMinutes(3));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $pngNow = now('Pacific/Port_Moresby');
        $todayStart = $pngNow->copy()->startOfDay();
        $runSnapshot = $runs->snapshot(30);
        $latestBackupAttempt = $runSnapshot['latest_attempts']['database-backup'] ?? null;
        $latestBackupSuccess = $runSnapshot['latest_successes']['database-backup'] ?? null;
        $latestMaintenanceAttempt = $runSnapshot['latest_attempts']['database-maintenance'] ?? null;
        $latestMaintenanceSuccess = $runSnapshot['latest_successes']['database-maintenance'] ?? null;
        $isToday = static function (?array $run) use ($todayStart): bool {
            if ($run === null) return false;
            return \Illuminate\Support\Carbon::parse($run['started_at'], 'UTC')
                ->setTimezone('Pacific/Port_Moresby')->toDateString() === $todayStart->toDateString();
        };
        $backupSuccessToday = $isToday($latestBackupSuccess);
        $maintenanceSuccessToday = $isToday($latestMaintenanceSuccess);
        $backupAttemptToday = $isToday($latestBackupAttempt);
        $maintenanceAttemptToday = $isToday($latestMaintenanceAttempt);
        $backupStatus = $backupAttemptToday && $latestBackupAttempt['status'] === 'running'
            ? 'running'
            : ($backupAttemptToday && $latestBackupAttempt['status'] === 'failed'
                ? 'failed'
                : ($backupSuccessToday ? 'completed'
                    : ($pngNow->greaterThanOrEqualTo($todayStart->copy()->setTime(0,10)) ? 'overdue' : 'scheduled')));
        $maintenanceStatus = $maintenanceAttemptToday && $latestMaintenanceAttempt['status'] === 'running'
            ? 'running'
            : ($maintenanceAttemptToday && $latestMaintenanceAttempt['status'] === 'failed'
                ? 'failed'
                : ($maintenanceSuccessToday ? 'completed'
                    : (!$backupSuccessToday && $pngNow->greaterThanOrEqualTo($todayStart->copy()->setTime(0,35))
                        ? 'blocked_missing_backup'
                        : ($pngNow->greaterThanOrEqualTo($todayStart->copy()->setTime(0,35)) ? 'overdue' : 'scheduled'))));

        return view('companies.system-schedule', [
            'company' => $company,
            'output' => trim(Artisan::output()),
            'schedulerHeartbeatAt' => $heartbeatAt,
            'schedulerHeartbeatHealthy' => $heartbeatHealthy,
            'backupStatus' => $backupStatus,
            'maintenanceStatus' => $maintenanceStatus,
            'latestBackupSuccess' => $latestBackupSuccess,
            'latestMaintenanceSuccess' => $latestMaintenanceSuccess,
            'taskRuns' => $runSnapshot['recent'],
        ]);
    }

    public function logs(Request $request)
    {
        $company = $this->company($request, 'system.logs.view');
        $applicationDirectory = storage_path('logs');
        $files = collect(is_dir($applicationDirectory) && !is_link($applicationDirectory)
            ? File::files($applicationDirectory)
            : [])
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.log')
                && is_file($file->getPathname()) && !is_link($file->getPathname()))
            ->map(fn ($file) => $file->getFilename())
            ->values()
            ->all();

        $hostDirectory = storage_path('app/private/host-logs');
        $hostFiles = [];
        if (is_dir($hostDirectory) && !is_link($hostDirectory)) {
            $hostFiles = collect(File::files($hostDirectory))
                ->filter(fn ($file) =>
                    preg_match('/^host-[a-z0-9-]+\\.(log|txt)$/i', $file->getFilename()) === 1
                    && is_file($file->getPathname())
                    && !is_link($file->getPathname())
                )
                ->map(fn ($file) => $file->getFilename())
                ->values()
                ->all();
        }

        $files = array_values(array_merge($files, $hostFiles));
        $selected = (string) $request->query('file', $files[0] ?? '');
        abort_unless($selected !== '' && in_array($selected, $files, true), 404);

        $isHostSnapshot = str_starts_with($selected, 'host-');
        if ($isHostSnapshot) {
            abort_unless(is_dir($hostDirectory) && !is_link($hostDirectory), 404);
            $path = $hostDirectory . DIRECTORY_SEPARATOR . basename($selected);
            abort_unless(is_file($path) && !is_link($path) && is_readable($path), 404);
        } else {
            $path = $applicationDirectory . DIRECTORY_SEPARATOR . basename($selected);
            abort_unless(is_file($path) && !is_link($path) && is_readable($path), 404);
        }

        $contents = file_get_contents($path) ?: '';
        $contents = substr($contents, -250000);
        $lines = array_slice(preg_split('/\\R/', $contents) ?: [], -500);
        $modifiedAt = date('Y-m-d H:i:s', (int) filemtime($path));

        $this->audit($company, $request, 'SYSTEM LOG FILE VIEWED', [
            'file' => $selected,
            'source' => $isHostSnapshot ? 'host_snapshot' : 'application',
        ]);
        return view('companies.system-logs', [
            'company' => $company,
            'files' => $files,
            'selected' => $selected,
            'lines' => $lines,
            'truncated' => strlen($contents) >= 250000,
            'source' => $isHostSnapshot ? 'Host / Docker snapshot (read-only)' : 'Laravel application log',
            'modifiedAt' => $modifiedAt,
        ]);
    }
}
