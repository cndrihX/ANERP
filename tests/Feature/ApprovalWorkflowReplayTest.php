<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ApprovalWorkflowReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_manager_employee_create_is_staged_then_executed_only_after_hod_approval(): void
    {
        $company = Company::create(['name' => 'Approval Replay Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'approval-hr-manager');
        $hod = $this->member($company, 'hr_hod', 'approval-hr-hod');

        $payload = [
            'employee_number' => 'APPROVAL-EMP-001',
            'first_name' => 'Pending',
            'last_name' => 'Employee',
            'department' => 'Human Resources',
            'base_salary' => 1500,
            'pay_frequency' => 'fortnightly',
            'tax_residency' => 'resident',
        ];

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), $payload)
            ->assertRedirect(route('approvals.index'));

        $request = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->first();

        self::assertNotNull($request);
        self::assertSame('pending', $request->status);
        self::assertNotNull($request->initiator_mfa_verified_at);
        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-EMP-001',
        ]);

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.approve', $request->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('mfa_verified_user_id', $hod->id)
            ->assertSessionHas('active_company_id', $company->id);

        $approvalResult = DB::table('approval_requests')->where('id', $request->id)->first();
        self::assertSame('approved', $approvalResult->status, (string) ($approvalResult->execution_error ?? 'Approval status was not approved.'));
        self::assertNull($approvalResult->execution_error);

        $this->assertDatabaseHas('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-EMP-001',
            'first_name' => 'Pending',
            'last_name' => 'Employee',
            'user_id' => null,
        ]);

        $this->assertDatabaseHas('approval_requests', [
            'id' => $request->id,
            'status' => 'approved',
            'reviewed_by' => $hod->id,
        ]);
    }

    public function test_hr_manager_cannot_approve_their_own_employee_change(): void
    {
        $company = Company::create(['name' => 'Approval Self Review Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'approval-self-manager');

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'APPROVAL-SELF-001',
                'first_name' => 'Self',
                'last_name' => 'Review',
                'department' => 'Human Resources',
                'base_salary' => 1000,
                'pay_frequency' => 'monthly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect(route('approvals.index'));

        // The request payload is encrypted; identify it by the HR people create.
        $request = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->first();

        self::assertNotNull($request);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('approvals.approve', $request->id))
            ->assertForbidden();

        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-SELF-001',
        ]);
    }

    public function test_inventory_product_update_is_queued_and_can_be_safely_reversed(): void
    {
        $company = Company::create(['name' => 'Inventory Reversal Co', 'is_active' => true]);
        $manager = $this->member($company, 'inventory_manager', 'inventory-reversal-manager');
        $hod = $this->member($company, 'warehouse_hod', 'inventory-reversal-hod');

        $productId = DB::table('products')->insertGetId([
            'company_id' => $company->id,
            'sku' => 'REV-001',
            'name' => 'Original product name',
            'description' => 'Original description',
            'unit' => 'each',
            'standard_cost' => 10.00,
            'selling_price' => 15.00,
            'track_stock' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->patch(route('inventory.products.update', $productId), [
                'sku' => 'REV-001',
                'name' => 'Changed product name',
                'unit' => 'each',
                'standard_cost' => 12.50,
                'selling_price' => 18.00,
                'track_stock' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('module_key', 'inventory')
            ->where('submodule_key', 'products')
            ->where('action_key', 'update')
            ->where('initiator_user_id', $manager->id)
            ->firstOrFail();

        self::assertSame('pending', $approval->status);
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Original product name',
            'standard_cost' => '10.00',
        ]);

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $approved = DB::table('approval_requests')->where('id', $approval->id)->firstOrFail();
        self::assertSame('approved', $approved->status);
        self::assertTrue((bool) $approved->reversal_available);
        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Changed product name',
            'standard_cost' => '12.50',
            'selling_price' => '18.00',
        ]);
        $this->assertDatabaseMissing('company_product_change_requests', [
            'company_id' => $company->id,
            'product_id' => $productId,
            'status' => 'pending',
        ]);
        self::assertSame('guarded_inventory_update', json_decode(
            \Illuminate\Support\Facades\Crypt::decryptString($approved->after_snapshot_encrypted),
            true,
            64,
            JSON_THROW_ON_ERROR
        )['strategy']);

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.reverse', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Original product name',
            'description' => 'Original description',
            'standard_cost' => '10.00',
            'selling_price' => '15.00',
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'reversed',
        ]);
    }

    public function test_inventory_approval_reversal_refuses_a_record_changed_after_approval(): void
    {
        $company = Company::create(['name' => 'Inventory Reversal Conflict Co', 'is_active' => true]);
        $manager = $this->member($company, 'inventory_manager', 'inventory-conflict-manager');
        $hod = $this->member($company, 'warehouse_hod', 'inventory-conflict-hod');

        $productId = DB::table('products')->insertGetId([
            'company_id' => $company->id,
            'sku' => 'REV-002',
            'name' => 'Original product name',
            'description' => 'Original description',
            'unit' => 'each',
            'standard_cost' => 10.00,
            'selling_price' => 15.00,
            'track_stock' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->patch(route('inventory.products.update', $productId), [
                'sku' => 'REV-002',
                'name' => 'Approved product name',
                'unit' => 'each',
                'standard_cost' => 11.00,
                'selling_price' => 16.00,
                'track_stock' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('module_key', 'inventory')
            ->where('submodule_key', 'products')
            ->where('action_key', 'update')
            ->where('initiator_user_id', $manager->id)
            ->firstOrFail();

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Approved product name',
            'standard_cost' => '11.00',
            'selling_price' => '16.00',
        ]);

        DB::table('products')->where('id', $productId)->update([
            'name' => 'Later legitimate edit',
            'updated_at' => now()->addSecond(),
        ]);

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.reverse', $approval->id))
            ->assertStatus(409);

        $this->assertDatabaseHas('products', [
            'id' => $productId,
            'name' => 'Later legitimate edit',
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
        ]);
    }

    public function test_ordered_hr_approval_stages_do_not_execute_until_the_final_hod_approves(): void
    {
        $company = Company::create(['name' => 'Sequential Approval Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'sequential-hr-manager');
        $owner = $this->member($company, 'owner', 'sequential-company-owner');
        $firstHod = $this->member($company, 'hr_hod', 'sequential-hr-hod');
        $finalHod = $this->member($company, 'hr_payroll_hod', 'sequential-final-hod');

        app(\App\Services\CompanyApprovalPolicyService::class)
            ->policyFor((int) $company->id, 'hr', 'people', 'create');
        DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->update([
                'approval_stage_role_codes' => json_encode(['hr_hod', 'hr_payroll_hod'], JSON_THROW_ON_ERROR),
            ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'APPROVAL-MULTI-001',
                'first_name' => 'Sequential',
                'last_name' => 'Employee',
                'department' => 'Human Resources',
                'base_salary' => 1800,
                'pay_frequency' => 'fortnightly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->firstOrFail();

        self::assertSame(['hr_hod', 'hr_payroll_hod'], json_decode($approval->approval_stage_role_codes, true));
        self::assertSame(0, (int) $approval->approval_stage_index);

        $this->actingAs($finalHod)
            ->withSession($this->sessionData($company, $finalHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertForbidden();

        $stillAtFirstStage = DB::table('approval_requests')->where('id', $approval->id)->firstOrFail();
        self::assertSame('pending', $stillAtFirstStage->status);
        self::assertSame(0, (int) $stillAtFirstStage->approval_stage_index);

        $this->actingAs($firstHod)
            ->withSession($this->sessionData($company, $firstHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect(route('approvals.show', $approval->id))
            ->assertSessionHasNoErrors();

        $afterFirstStage = DB::table('approval_requests')->where('id', $approval->id)->firstOrFail();
        self::assertSame('pending', $afterFirstStage->status);
        self::assertSame(1, (int) $afterFirstStage->approval_stage_index);
        $history = json_decode($afterFirstStage->approval_history, true);
        self::assertCount(1, $history);
        self::assertSame('approved', $history[0]['decision']);
        $this->actingAs($firstHod)
            ->withSession($this->sessionData($company, $firstHod))
            ->get(route('approvals.show', $approval->id))
            ->assertOk()
            ->assertSee('Approval stages');
        self::assertSame('hr_hod', $history[0]['reviewer_role_code']);
        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-MULTI-001',
        ]);

        $this->actingAs($firstHod)
            ->withSession($this->sessionData($company, $firstHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertForbidden();

        $this->actingAs($owner)
            ->withSession($this->sessionData($company, $owner))
            ->post(route('approvals.approve', $approval->id))
            ->assertForbidden();

        $stillPending = DB::table('approval_requests')->where('id', $approval->id)->firstOrFail();
        self::assertSame('pending', $stillPending->status);
        self::assertSame(1, (int) $stillPending->approval_stage_index);

        $this->actingAs($finalHod)
            ->withSession($this->sessionData($company, $finalHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect(route('approvals.show', $approval->id))
            ->assertSessionHasNoErrors();

        $completed = DB::table('approval_requests')->where('id', $approval->id)->firstOrFail();
        self::assertSame('approved', $completed->status);
        $history = json_decode($completed->approval_history, true);
        self::assertCount(2, $history);
        self::assertSame('hr_payroll_hod', $history[1]['reviewer_role_code']);
        self::assertSame('approved', $history[1]['decision']);
        $this->assertDatabaseHas('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-MULTI-001',
            'first_name' => 'Sequential',
            'last_name' => 'Employee',
        ]);
    }

    public function test_repeated_approval_stages_require_different_hod_users(): void
    {
        $company = Company::create(['name' => 'Distinct Stage Reviewers Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'distinct-stage-manager');
        $firstHod = $this->member($company, 'hr_hod', 'distinct-stage-first-hod');
        $secondHod = $this->member($company, 'hr_hod', 'distinct-stage-second-hod');

        app(\App\Services\CompanyApprovalPolicyService::class)
            ->policyFor((int) $company->id, 'hr', 'people', 'create');
        DB::table('company_approval_policies')
            ->where('company_id', $company->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->update([
                'approval_required' => false,
                'approval_stage_role_codes' => json_encode(['hr_hod', 'hr_hod'], JSON_THROW_ON_ERROR),
            ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'APPROVAL-DISTINCT-001',
                'first_name' => 'Distinct',
                'last_name' => 'Reviewers',
                'department' => 'Human Resources',
                'base_salary' => 1100,
                'pay_frequency' => 'monthly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->firstOrFail();

        $this->actingAs($firstHod)
            ->withSession($this->sessionData($company, $firstHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect(route('approvals.show', $approval->id));

        $this->actingAs($firstHod)
            ->withSession($this->sessionData($company, $firstHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertForbidden();

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'pending',
            'approval_stage_index' => 1,
        ]);
        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-DISTINCT-001',
        ]);

        $this->actingAs($secondHod)
            ->withSession($this->sessionData($company, $secondHod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect(route('approvals.show', $approval->id))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'approval_stage_index' => 1,
        ]);
        $this->assertDatabaseHas('employees', [
            'company_id' => $company->id,
            'employee_number' => 'APPROVAL-DISTINCT-001',
        ]);
    }

    private function member(Company $company, string $role, string $label): User
    {
        $user = User::create([
            'name' => $label,
            'email' => $label . '-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->forceFill([
            'mfa_enabled_at' => now(),
            'mfa_secret' => 'test-encrypted-secret',
        ])->save();
        $user->companies()->attach($company->id, [
            'role_code' => $role,
            'is_active' => true,
        ]);

        return $user;
    }

    private function sessionData(Company $company, User $user): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }

    public function test_exceeded_approval_limit_blocks_replay_when_no_eligible_stage_exists(): void
    {
        $company = Company::create(['name' => 'Limit Guard Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'limit-hr-manager');
        $hod = $this->member($company, 'hr_hod', 'limit-hr-hod');

        DB::table('company_org_approval_limits')->insert([
            'company_id' => $company->id,
            'role_code' => 'hr_hod',
            'module_key' => 'hr',
            'submodule_key' => 'people',
            'action_key' => 'create',
            'currency' => 'PGK',
            'amount_limit' => 1000.00,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'LIMIT-EMP-001',
                'first_name' => 'OverLimit',
                'last_name' => 'Employee',
                'department' => 'Human Resources',
                'base_salary' => 2500,
                'pay_frequency' => 'fortnightly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->firstOrFail();

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasErrors('approval');

        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'LIMIT-EMP-001',
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'execution_failed',
        ]);
    }

    public function test_unmatched_configured_approval_limit_blocks_replay(): void
    {
        $company = Company::create(['name' => 'Unmatched Limit Co', 'is_active' => true]);
        $manager = $this->member($company, 'hr_manager', 'unmatched-hr-manager');
        $hod = $this->member($company, 'hr_hod', 'unmatched-hr-hod');

        DB::table('company_org_approval_limits')->insert([
            'company_id' => $company->id,
            'role_code' => 'finance_approver',
            'module_key' => 'hr',
            'submodule_key' => 'people',
            'action_key' => 'create',
            'currency' => 'PGK',
            'amount_limit' => 50000.00,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($manager)
            ->withSession($this->sessionData($company, $manager))
            ->post(route('hr.employees.store'), [
                'employee_number' => 'UNMATCHED-EMP-001',
                'first_name' => 'Unmatched',
                'last_name' => 'Employee',
                'department' => 'Human Resources',
                'base_salary' => 1500,
                'pay_frequency' => 'fortnightly',
                'tax_residency' => 'resident',
            ])
            ->assertRedirect(route('approvals.index'));

        $approval = DB::table('approval_requests')
            ->where('company_id', $company->id)
            ->where('initiator_user_id', $manager->id)
            ->where('module_key', 'hr')
            ->where('submodule_key', 'people')
            ->where('action_key', 'create')
            ->firstOrFail();

        $this->actingAs($hod)
            ->withSession($this->sessionData($company, $hod))
            ->post(route('approvals.approve', $approval->id))
            ->assertRedirect()
            ->assertSessionHasErrors('approval');

        $this->assertDatabaseMissing('employees', [
            'company_id' => $company->id,
            'employee_number' => 'UNMATCHED-EMP-001',
        ]);
    }
}
