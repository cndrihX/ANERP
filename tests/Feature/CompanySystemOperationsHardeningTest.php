<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class CompanySystemOperationsHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_configuration_script_rolls_back_network_hostname_timezone_and_chrony_on_later_failure(): void
    {
        [$owner, $company] = $this->workspace('Host Script Test');

        DB::table('company_system_settings')->insert([
            'company_id' => $company->id,
            'settings' => json_encode([
                'network' => [
                    'interface' => 'ens160',
                    'ip_address' => '192.168.50.20',
                    'cidr' => 24,
                    'gateway' => '192.168.50.1',
                    'dns_primary' => '192.168.50.1',
                    'dns_secondary' => '1.1.1.1',
                    'hostname' => 'anerp-test.local',
                ],
                'clock' => [
                    'timezone' => 'Pacific/Port_Moresby',
                    'ntp_enabled' => true,
                    'ntp_servers' => ['pool.ntp.org', 'time.cloudflare.com'],
                ],
            ], JSON_THROW_ON_ERROR),
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('company.system-operations.host-config'));

        $response->assertOk();
        $script = $response->getContent();
        self::assertStringContainsString('ROLLBACK_REQUIRED=1', $script);
        self::assertStringContainsString('trap on_error ERR', $script);
        self::assertStringContainsString('ORIGINAL_HOSTNAME=', $script);
        self::assertStringContainsString('ORIGINAL_TIMEZONE=', $script);
        self::assertStringContainsString('CHRONY_CONFIG_WAS_PRESENT', $script);
        self::assertStringContainsString('rollback_all', $script);
        self::assertStringContainsString('ROLLBACK_REQUIRED=0', $script);
        self::assertStringContainsString('timedatectl set-timezone', $script);
    }

    public function test_scheduler_panel_reports_recent_and_stale_scheduler_heartbeats(): void
    {
        [$owner, $company] = $this->workspace('Scheduler Heartbeat Test');
        $path = storage_path('app/anerp-scheduler-heartbeat');
        File::ensureDirectoryExists(dirname($path));

        try {
            File::put($path, now()->toIso8601String());

            $recent = $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->get(route('company.system-operations.schedule'));

            $recent->assertOk()
                ->assertViewHas('schedulerHeartbeatHealthy', true)
                ->assertSee('Recently active');

            File::put($path, now()->subMinutes(5)->toIso8601String());

            $stale = $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->get(route('company.system-operations.schedule'));

            $stale->assertOk()
                ->assertViewHas('schedulerHeartbeatHealthy', false)
                ->assertSee('Not recently observed');
        } finally {
            File::delete($path);
        }
    }

    public function test_scheduler_panel_shows_recorded_backup_and_maintenance_execution_history(): void
    {
        [$owner, $company] = $this->workspace('Scheduler Execution History Test');
        $logger = app(\App\Services\ApplianceTaskRunLogger::class);

        $backupRun = $logger->start('database-backup', ['reason' => 'QA scheduler acceptance']);
        $logger->succeeded($backupRun, ['filename' => 'anerp-db-QA.dump', 'size' => 1024]);

        $maintenanceRun = $logger->start('database-maintenance');
        $logger->succeeded($maintenanceRun, ['expired_backups_removed' => 0]);

        $response = $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('company.system-operations.schedule'));

        $response->assertOk()
            ->assertViewHas('backupStatus', 'completed')
            ->assertViewHas('maintenanceStatus', 'completed')
            ->assertSee('Recent task execution history')
            ->assertSee('database-backup')
            ->assertSee('database-maintenance')
            ->assertSee('anerp-db-QA.dump');
    }

    public function test_system_logs_include_only_safe_read_only_host_snapshots(): void
    {
        [$owner, $company] = $this->workspace('Host Log Snapshot Test');
        $directory = storage_path('app/private/host-logs');
        File::deleteDirectory($directory);
        File::ensureDirectoryExists($directory);
        File::put($directory . '/host-docker-compose.log', "Docker compose snapshot entry\n");
        File::put($directory . '/host-operations.txt', "Disk usage snapshot entry\n");

        try {
            $response = $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->get(route('company.system-operations.logs', ['file' => 'host-docker-compose.log']));

            $response->assertOk()
                ->assertSee('Host / Docker snapshot (read-only)')
                ->assertSee('Docker compose snapshot entry');

            $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->get(route('company.system-operations.logs', ['file' => '../.env']))
                ->assertNotFound();
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function workspace(string $name): array
    {
        $owner = User::create([
            'name' => 'Company Owner',
            'email' => 'owner-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $owner->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_secret' => 'test-encrypted-secret',
        ])->save();

        $company = Company::create(['name' => $name, 'is_active' => true]);
        $owner->companies()->attach($company->id, [
            'role_code' => 'owner',
            'is_active' => true,
        ]);

        return [$owner, $company];
    }

    private function companySession(User $user, Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
