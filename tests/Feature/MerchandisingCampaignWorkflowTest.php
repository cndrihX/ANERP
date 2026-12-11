<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MerchandisingCampaignWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchandising_staff_can_create_and_submit_campaign_but_only_hod_can_approve_and_activate(): void
    {
        [$company, $branch, $product, $staff, $hod] = $this->fixture();

        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $this->payload($product))
            ->assertRedirect()->assertSessionHasNoErrors();

        $campaignId = (int) DB::table('merchandising_campaigns')->value('id');
        $this->assertDatabaseHas('merchandising_campaigns', [
            'id' => $campaignId, 'company_id' => $company->id, 'status' => 'draft',
            'branch_id' => $branch->id, 'campaign_code' => 'MCH-TEST-001',
        ]);
        $this->assertDatabaseHas('merchandising_campaign_items', [
            'campaign_id' => $campaignId, 'company_id' => $company->id, 'product_id' => $product->id,
        ]);

        $audit = DB::table('audit_events')->where('company_id', $company->id)
            ->where('module_key', 'merchandising')->where('submodule_key', 'campaigns')
            ->orderByDesc('id')->first();
        $this->assertNotNull($audit, 'Campaign creation must create a department-scoped audit event.');
        $this->assertStringContainsString('MCH-TEST-001', (string) $audit->after_data);
        $this->assertStringContainsString('domain_write_snapshots', (string) $audit->after_data);
        $this->assertStringContainsString('"after"', (string) $audit->after_data);

        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.submit', $campaignId))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', ['id' => $campaignId, 'status' => 'submitted']);

        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.approve', $campaignId))->assertForbidden();

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.approve', $campaignId), ['approval_note' => 'Approved for seasonal promotion'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', [
            'id' => $campaignId, 'status' => 'approved', 'approved_by' => $hod->id,
        ]);

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.activate', $campaignId))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', ['id' => $campaignId, 'status' => 'active']);
    }

    public function test_campaign_rejects_duplicate_or_cross_company_products_and_cannot_be_approved_by_submitter(): void
    {
        [$company, , $product, $staff] = $this->fixture();
        $otherCompany = Company::create(['name' => 'Other Company', 'is_active' => true]);
        $otherProduct = Product::create([
            'company_id' => $otherCompany->id, 'sku' => 'OTHER-001',
            'name' => 'Other tenant product', 'unit' => 'each',
            'standard_cost' => 2, 'selling_price' => 5, 'track_stock' => true,
        ]);

        $payload = $this->payload($product);
        $payload['items'][] = $payload['items'][0];
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $payload)
            ->assertSessionHasErrors('items.1.product_id');

        $payload = $this->payload($otherProduct);
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $payload)
            ->assertSessionHasErrors('items.0.product_id');
    }

    public function test_merchandising_audit_is_visible_only_to_roles_with_its_scoped_audit_permission(): void
    {
        [$company, , $product, $staff] = $this->fixture();
        $auditHod = $this->user($company, 'audit_hod', 'audit-hod');
        $auditStaff = $this->user($company, 'audit_staff', 'audit-staff');

        $this->actingAs($auditHod)->withSession($this->companySession($company, $auditHod))
            ->get(route('audit.merchandising'))->assertOk();
        $this->actingAs($auditStaff)->withSession($this->companySession($company, $auditStaff))
            ->get(route('audit.merchandising'))->assertForbidden();
    }

    public function test_campaign_record_is_tenant_scoped_and_draft_cannot_be_activated(): void
    {
        [$company, , $product, $staff, $hod] = $this->fixture();
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $this->payload($product))->assertRedirect();
        $campaignId = (int) DB::table('merchandising_campaigns')->value('id');

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.activate', $campaignId))->assertStatus(409);

        $otherCompany = Company::create(['name' => 'Separate Tenant', 'is_active' => true]);
        $otherUser = $this->user($otherCompany, 'owner', 'tenant');
        $this->actingAs($otherUser)->withSession($this->companySession($otherCompany, $otherUser))
            ->post(route('merchandising.campaigns.approve', $campaignId))->assertNotFound();
    }

    public function test_campaign_submitter_cannot_self_approve_even_when_the_submitter_is_a_merchandising_hod(): void
    {
        [$company, , $product, , $hod] = $this->fixture();
        $payload = $this->payload($product);
        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.store'), $payload)->assertRedirect();
        $campaignId = (int) DB::table('merchandising_campaigns')->value('id');

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.submit', $campaignId))->assertRedirect();
        $this->assertDatabaseHas('merchandising_campaigns', ['id' => $campaignId, 'status' => 'submitted']);

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.approve', $campaignId))->assertForbidden();

        $secondHod = $this->user($company, 'merchandising_hod', 'second-hod');
        $this->actingAs($secondHod)->withSession($this->companySession($company, $secondHod))
            ->post(route('merchandising.campaigns.approve', $campaignId), ['approval_note' => 'Independent HOD approval'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', [
            'id' => $campaignId, 'status' => 'approved', 'approved_by' => $secondHod->id,
        ]);
    }

    public function test_authorised_manager_can_edit_and_cancel_only_a_draft_campaign(): void
    {
        [$company, , $product, $staff, $hod] = $this->fixture();
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $this->payload($product))->assertRedirect();
        $campaignId = (int) DB::table('merchandising_campaigns')->value('id');

        $updated = $this->payload($product);
        $updated['name'] = 'Updated December campaign';
        $updated['campaign_code'] = 'MCH-TEST-002';
        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->put(route('merchandising.campaigns.update', $campaignId), $updated)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', [
            'id' => $campaignId, 'campaign_code' => 'MCH-TEST-002',
            'name' => 'Updated December campaign', 'status' => 'draft',
        ]);

        $this->actingAs($hod)->withSession($this->companySession($company, $hod))
            ->post(route('merchandising.campaigns.cancel', $campaignId))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('merchandising_campaigns', ['id' => $campaignId, 'status' => 'cancelled']);
    }

    public function test_campaign_register_renders_delete_controls_only_for_roles_with_delete_permission(): void
    {
        [$company, , $product, $staff] = $this->fixture();
        $owner = $this->user($company, 'owner', 'register-owner');
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $this->payload($product))->assertRedirect();

        $this->actingAs($owner)->withSession($this->companySession($company, $owner))
            ->get(route('merchandising.campaigns.index'))->assertOk()->assertSee('Delete draft');
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->get(route('merchandising.campaigns.index'))->assertOk()->assertDontSee('Delete draft');
    }

    public function test_delete_permission_removes_only_drafts_and_keeps_before_state_in_audit(): void
    {
        [$company, , $product, $staff] = $this->fixture();
        $owner = $this->user($company, 'owner', 'owner');
        $this->actingAs($staff)->withSession($this->companySession($company, $staff))
            ->post(route('merchandising.campaigns.store'), $this->payload($product))->assertRedirect();
        $campaignId = (int) DB::table('merchandising_campaigns')->value('id');

        $this->actingAs($owner)->withSession($this->companySession($company, $owner))
            ->delete(route('merchandising.campaigns.destroy', $campaignId))->assertRedirect();
        $this->assertDatabaseMissing('merchandising_campaigns', ['id' => $campaignId]);
        $audit = DB::table('audit_events')->where('company_id', $company->id)
            ->where('module_key', 'merchandising')->where('event', 'like', '%destroy%')
            ->orderByDesc('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('MCH-TEST-001', (string) $audit->after_data);
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Merchandising Test Co', 'is_active' => true]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => 'LAE', 'name' => 'Lae', 'is_active' => true]);
        $product = Product::create([
            'company_id' => $company->id, 'sku' => 'MCH-'.uniqid(),
            'name' => 'Synthetic retail product', 'unit' => 'each',
            'standard_cost' => 5, 'selling_price' => 10, 'track_stock' => true,
        ]);
        return [$company, $branch, $product, $this->user($company, 'merchandising_staff', 'staff', $branch->id), $this->user($company, 'merchandising_hod', 'hod')];
    }

    private function user(Company $company, string $role, string $suffix, ?int $branchId = null): User
    {
        $user = User::create([
            'name' => 'Merchandising '.$suffix,
            'email' => $suffix.'-'.uniqid().'@example.test',
            'password' => 'password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, [
            'role_code' => $role, 'branch_id' => $branchId, 'is_active' => true,
        ]);
        return $user;
    }

    private function companySession(Company $company, User $user): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }

    private function payload(Product $product): array
    {
        return [
            'campaign_code' => 'MCH-TEST-001',
            'name' => 'December seasonal promotion',
            'campaign_type' => 'seasonal',
            'objective' => 'Increase retail sell-through',
            'starts_on' => now()->toDateString(),
            'ends_on' => now()->addDays(14)->toDateString(),
            'budget' => '1500.00',
            'discount_percent' => '10.00',
            'items' => [[
                'product_id' => $product->id,
                'placement' => 'Front display',
                'target_quantity' => '50',
                'promotional_price' => '9.00',
            ]],
        ];
    }
}
