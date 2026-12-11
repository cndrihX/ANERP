<?php

namespace Tests\\Feature;

use App\\Models\\Company;
use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

final class CompanyHelpTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_owner_sees_the_role_aware_tree_and_business_workflow_guides(): void
    {
        [$owner, $company] = $this->workspace('owner');

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('help.index'))
            ->assertOk()
            ->assertSee('Guides, workflows and documentation')
            ->assertSee('Your ERP module tree')
            ->assertSee('Company Administration')
            ->assertSee('Finance & Accounting')
            ->assertSee('Purchase to pay')
            ->assertSee('Order to cash')
            ->assertSee('Stock control and warehouse movement')
            ->assertSee('Roles, approvals and safe transaction handling')
            ->assertSee('Search only finds guides and screens available to your active company role.');
    }

    public function test_help_tree_does_not_show_modules_the_active_company_role_cannot_read(): void
    {
        [$viewer, $company] = $this->workspace('viewer');

        $this->actingAs($viewer)
            ->withSession($this->companySession($viewer, $company))
            ->get(route('help.index'))
            ->assertOk()
            ->assertSee('Your ERP module tree')
            ->assertSee('Inventory & Warehousing')
            ->assertDontSee('Company Administration')
            ->assertDontSee('Finance & Accounting')
            ->assertDontSee('Payroll');
    }

    private function workspace(string $role): array
    {
        $company = Company::create([
            'name' => 'Help Centre Test Company',
            'is_active' => true,
        ]);
        $user = User::create([
            'name' => ucfirst($role) . ' Help User',
            'email' => 'help-' . $role . '-' . uniqid() . '@example.test',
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

        return [$user, $company];
    }

    private function companySession(User $user, Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
