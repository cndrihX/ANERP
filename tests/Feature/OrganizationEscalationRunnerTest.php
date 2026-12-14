<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyNotificationService;
use App\Services\OrganizationEscalationRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class OrganizationEscalationRunnerTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_pending_approval_is_notified_once_through_active_role_target(): void
    {
        $company = Company::create(['name' => 'Escalation Company', 'is_active' => true]);
        $initiator = User::create([
            'name' => 'Approval Initiator',
            'email' => 'initiator-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $recipient = User::create([
            'name' => 'Escalation Recipient',
            'email' => 'recipient-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);

        $initiator->companies()->attach($company->id, [
            'role_code' => 'viewer', 'is_active' => true,
        ]);
        $recipient->companies()->attach($company->id, [
            'role_code' => 'viewer', 'is_active' => true,
        ]);

        $roleIds = [];
        foreach (['manager', 'supervisor'] as $roleCode) {
            $roleIds[$roleCode] = (int) DB::table('company_roles')->insertGetId([
                'company_id' => $company->id,
                'role_code' => $roleCode,
                'name' => ucfirst($roleCode),
                'permissions' => json_encode([]),
                'is_system' => false,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('company_user_roles')->insert([
            'company_id' => $company->id,
            'user_id' => $recipient->id,
            'role_code' => 'supervisor',
            'branch_id' => null,
            'is_primary' => false,
            'is_active' => true,
            'org_graph_managed' => true,
            'assigned_by' => $initiator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $approvalId = (int) DB::table('approval_requests')->insertGetId([
            'company_id' => $company->id,
            'initiator_user_id' => $initiator->id,
            'initiator_name' => $initiator->name,
            'initiator_email' => $initiator->email,
            'initiator_role_code' => 'manager',
            'module_key' => 'payroll',
            'submodule_key' => 'runs',
            'action_key' => 'approve',
            'request_method' => 'POST',
            'request_uri' => '/payroll/runs/1/approve',
            'payload_encrypted' => 'test-encrypted-approval-payload',
            'approver_role_codes' => json_encode(['manager']),
            'approval_stage_role_codes' => json_encode(['manager', 'supervisor']),
            'approval_stage_index' => 0,
            'status' => 'pending',
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $routeId = (int) DB::table('company_org_escalation_routes')->insertGetId([
            'company_id' => $company->id,
            'source_type' => 'role',
            'source_id' => $roleIds['manager'],
            'target_type' => 'role',
            'target_id' => $roleIds['supervisor'],
            'module_key' => 'payroll',
            'submodule_key' => 'runs',
            'action_key' => 'approve',
            'after_minutes' => 5,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notificationId = (int) DB::table('company_notifications')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $recipient->id,
            'type' => 'approval_escalation',
            'title' => 'Approval escalation',
            'message' => 'Test notification',
            'data' => json_encode(['approval_request_id' => $approvalId]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notifications = \Mockery::mock(CompanyNotificationService::class);
        $notifications->shouldReceive('notifyUser')
            ->once()
            ->with(
                (int) $company->id,
                (int) $recipient->id,
                $recipient->email,
                'approval_escalation',
                \Mockery::type('string'),
                \Mockery::type('string'),
                \Mockery::on(fn (array $metadata): bool => $metadata['approval_request_id'] === $approvalId
                    && $metadata['route_id'] === $routeId)
            )
            ->andReturn($notificationId);
        $this->app->instance(CompanyNotificationService::class, $notifications);

        $runner = app(OrganizationEscalationRunner::class);
        self::assertSame(1, $runner->run(10));
        self::assertSame(0, $runner->run(10));

        self::assertDatabaseHas('company_org_escalation_events', [
            'company_id' => $company->id,
            'route_id' => $routeId,
            'approval_request_id' => $approvalId,
            'recipient_user_id' => $recipient->id,
            'notification_id' => $notificationId,
            'status' => 'sent',
        ]);
    }

    public function test_escalation_runner_ignores_inactive_routes(): void
    {
        $company = Company::create(['name' => 'No Escalation Company', 'is_active' => true]);
        DB::table('company_org_escalation_routes')->insert([
            'company_id' => $company->id,
            'source_type' => 'user',
            'source_id' => 1,
            'target_type' => 'user',
            'target_id' => 1,
            'module_key' => 'payroll',
            'submodule_key' => 'runs',
            'action_key' => 'approve',
            'after_minutes' => 30,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notifications = \Mockery::mock(CompanyNotificationService::class);
        $notifications->shouldNotReceive('notifyUser');
        $this->app->instance(CompanyNotificationService::class, $notifications);

        self::assertSame(0, app(OrganizationEscalationRunner::class)->run(10));
        self::assertDatabaseCount('company_org_escalation_events', 0);
    }
    public function test_pending_approval_is_not_escalated_until_current_stage_delay_has_elapsed(): void
    {
        $company = Company::create(['name' => 'Not Due Escalation Company', 'is_active' => true]);
        $initiator = User::create([
            'name' => 'Recent Stage Initiator',
            'email' => 'recent-stage-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $recipient = User::create([
            'name' => 'Notified User',
            'email' => 'notified-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        foreach ([$initiator, $recipient] as $user) {
            $user->companies()->attach($company->id, ['role_code' => 'viewer', 'is_active' => true]);
        }

        DB::table('approval_requests')->insert([
            'company_id' => $company->id,
            'initiator_user_id' => $initiator->id,
            'initiator_name' => $initiator->name,
            'initiator_email' => $initiator->email,
            'initiator_role_code' => 'viewer',
            'module_key' => 'payroll',
            'submodule_key' => 'runs',
            'action_key' => 'approve',
            'request_method' => 'POST',
            'request_uri' => '/payroll/runs/1/approve',
            'payload_encrypted' => 'test-encrypted-approval-payload',
            'approver_role_codes' => json_encode(['viewer']),
            'approval_stage_role_codes' => null,
            'approval_stage_index' => 0,
            'status' => 'pending',
            'created_at' => now()->subHours(2),
            // An old request with a recently entered/current stage must not
            // inherit the old request's entire age for escalation timing.
            'updated_at' => now(),
        ]);

        DB::table('company_org_escalation_routes')->insert([
            'company_id' => $company->id,
            'source_type' => 'user',
            'source_id' => $initiator->id,
            'target_type' => 'user',
            'target_id' => $recipient->id,
            'module_key' => 'payroll',
            'submodule_key' => 'runs',
            'action_key' => 'approve',
            'after_minutes' => 30,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notifications = \Mockery::mock(CompanyNotificationService::class);
        $notifications->shouldNotReceive('notifyUser');
        $this->app->instance(CompanyNotificationService::class, $notifications);

        self::assertSame(0, app(OrganizationEscalationRunner::class)->run(10));
        self::assertDatabaseCount('company_org_escalation_events', 0);
    }

}
