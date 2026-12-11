<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\InventoryLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MerchandisingPromotionPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_fixed_campaign_price_flows_to_sales_order_and_invoice_without_mutating_base_price(): void
    {
        [$company, $branch, $warehouse, $customer, $product, $creator, $approver, $fulfiller] = $this->fixture();
        InventoryLedger::record($company->id, $warehouse->id, $product->id, 'opening', 10, 20, $creator->id, 'merch_promo_opening');
        $campaignId = $this->campaign($company, $branch, $product, $creator, $approver, 0, 80);
        $salesStaff = $this->member($company, 'sales_staff', 'promo-sales-staff');

        $this->actingAs($salesStaff)->withSession($this->sessionData($company, $salesStaff))
            ->post(route('sales.orders.store'), [
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'order_number' => 'SO-MCH-PROMO-001',
                'order_date' => '2026-12-15',
                'gst_treatment' => 'out_of_scope',
                'lines' => [[
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 80,
                    'discount_percent' => 10,
                ]],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $order = SalesOrder::where('order_number', 'SO-MCH-PROMO-001')->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $this->assertSame(100.0, (float) $line->list_price);
        $this->assertSame(10.0, (float) $line->discount_percent);
        $this->assertSame(80.0, (float) $line->unit_price);
        $this->assertSame($campaignId, (int) $line->merchandising_campaign_id);
        $this->assertSame(100.0, (float) $product->fresh()->selling_price);

        $this->actingAs($approver)->withSession($this->sessionData($company, $approver))
            ->post(route('sales.orders.approve', $order->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($fulfiller)->withSession($this->sessionData($company, $fulfiller))
            ->post(route('sales.orders.fulfill', $order->id))->assertRedirect()->assertSessionHasNoErrors();

        $invoiceId = $order->refresh()->customer_invoice_id;
        $this->assertDatabaseHas('customer_invoice_lines', [
            'customer_invoice_id' => $invoiceId,
            'sales_order_line_id' => $line->id,
            'merchandising_campaign_id' => $campaignId,
            'unit_price' => '80.00',
            'net_amount' => '160.00',
        ]);
    }

    public function test_campaign_percentage_applies_and_branch_specific_campaign_does_not_leak_to_another_branch(): void
    {
        [$company, $branch, $warehouse, $customer, $product, $creator, $approver] = $this->fixture();
        $otherBranch = Branch::create([
            'company_id' => $company->id, 'code' => 'MT-HAGEN', 'name' => 'Mount Hagen', 'is_active' => true,
        ]);
        $campaignId = $this->campaign($company, $otherBranch, $product, $creator, $approver, 15, null);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('sales.orders.store'), [
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'order_number' => 'SO-MCH-BRANCH-001',
                'order_date' => '2026-12-15',
                'gst_treatment' => 'out_of_scope',
                'lines' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100]],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $order = SalesOrder::where('order_number', 'SO-MCH-BRANCH-001')->firstOrFail();
        $line = $order->lines()->firstOrFail();
        $this->assertSame(100.0, (float) $line->unit_price);
        $this->assertNull($line->merchandising_campaign_id);
        $this->assertDatabaseHas('merchandising_campaigns', ['id' => $campaignId, 'branch_id' => $otherBranch->id]);
    }

    public function test_company_wide_percentage_campaign_applies_to_the_effective_customer_price(): void
    {
        [$company, , $warehouse, $customer, $product, $creator, $approver] = $this->fixture();
        DB::table('customers')->where('id', $customer->id)->update(['max_discount_percent' => 0]);
        $campaignId = $this->campaign($company, null, $product, $creator, $approver, 15, null);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('sales.orders.store'), [
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'order_number' => 'SO-MCH-PERCENT-001',
                'order_date' => '2026-12-15',
                'gst_treatment' => 'out_of_scope',
                'lines' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100]],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $line = SalesOrder::where('order_number', 'SO-MCH-PERCENT-001')->firstOrFail()->lines()->firstOrFail();
        $this->assertSame(85.0, (float) $line->unit_price);
        $this->assertSame($campaignId, (int) $line->merchandising_campaign_id);
    }

    public function test_expired_and_draft_campaigns_do_not_affect_sales_order_prices(): void
    {
        [$company, $branch, $warehouse, $customer, $product, $creator, $approver] = $this->fixture();
        $expired = $this->campaign($company, $branch, $product, $creator, $approver, 0, 80);
        DB::table('merchandising_campaigns')->where('id', $expired)->update(['ends_on' => '2026-12-14']);
        $draft = $this->campaign($company, $branch, $product, $creator, $approver, 0, 70);
        DB::table('merchandising_campaigns')->where('id', $draft)->update(['status' => 'draft']);

        $this->actingAs($creator)->withSession($this->sessionData($company, $creator))
            ->post(route('sales.orders.store'), [
                'warehouse_id' => $warehouse->id,
                'customer_id' => $customer->id,
                'order_number' => 'SO-MCH-INACTIVE-001',
                'order_date' => '2026-12-15',
                'gst_treatment' => 'out_of_scope',
                'lines' => [['product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100]],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $line = SalesOrder::where('order_number', 'SO-MCH-INACTIVE-001')->firstOrFail()->lines()->firstOrFail();
        $this->assertSame(100.0, (float) $line->unit_price);
        $this->assertNull($line->merchandising_campaign_id);
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Merchandising Pricing Co', 'is_active' => true, 'gst_registered' => true]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => 'LAE', 'name' => 'Lae', 'is_active' => true]);
        $warehouse = Warehouse::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'code' => 'WH-MCH', 'name' => 'Merchandising Warehouse', 'is_active' => true]);
        $customer = Customer::create(['company_id' => $company->id, 'code' => 'CUST-MCH', 'name' => 'Merchandising Customer', 'max_discount_percent' => 10, 'is_active' => true]);
        $product = Product::create([
            'company_id' => $company->id, 'sku' => 'SKU-MCH-001', 'name' => 'Promotion Product',
            'unit' => 'each', 'standard_cost' => 20, 'selling_price' => 100, 'track_stock' => true, 'is_active' => true,
        ]);
        return [
            $company, $branch, $warehouse, $customer, $product,
            $this->owner($company, 'promo-creator'),
            $this->owner($company, 'promo-approver'),
            $this->owner($company, 'promo-fulfiller'),
        ];
    }

    private function campaign(Company $company, ?Branch $branch, Product $product, User $creator, User $approver, float $discount, ?float $promotionalPrice): int
    {
        $campaignId = DB::table('merchandising_campaigns')->insertGetId([
            'company_id' => $company->id,
            'branch_id' => $branch?->id,
            'campaign_code' => 'MCH-'.strtoupper(substr(uniqid(), -8)),
            'name' => 'December promotion',
            'campaign_type' => 'promotion',
            'objective' => 'Synthetic pricing integration test',
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-31',
            'budget' => 500,
            'discount_percent' => $discount,
            'status' => 'active',
            'submitted_by' => $creator->id,
            'submitted_at' => now(),
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('merchandising_campaign_items')->insert([
            'company_id' => $company->id,
            'campaign_id' => $campaignId,
            'product_id' => $product->id,
            'placement' => 'Front display',
            'target_quantity' => 20,
            'promotional_price' => $promotionalPrice,
            'display_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return $campaignId;
    }

    private function member(Company $company, string $role, string $label): User
    {
        $user = User::create(['name' => $label, 'email' => $label.'-'.uniqid().'@example.test', 'password' => 'password']);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => $role, 'is_active' => true]);
        return $user;
    }

    private function owner(Company $company, string $label): User
    {
        $user = User::create(['name' => $label, 'email' => $label.'-'.uniqid().'@example.test', 'password' => 'password']);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);
        return $user;
    }

    private function sessionData(Company $company, User $user): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }
}
