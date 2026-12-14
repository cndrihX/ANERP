<?php

namespace Tests\Feature;

use App\Domain\Organization\OrganizationArchitecturePlanService;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class OrganizationArchitecturePlanServiceTest extends TestCase
{
    use RefreshDatabase;

    private function publishBaseGraph(Company $company, array $graph): void
    {
        $architectureId = DB::table('company_org_architectures')->insertGetId([
            'company_id' => $company->id,
            'draft_graph' => json_encode($graph),
            'revision' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $versionId = DB::table('company_org_architecture_versions')->insertGetId([
            'company_id' => $company->id,
            'version_number' => 1,
            'schema_version' => 1,
            'graph_json' => json_encode($graph),
            'validation_report' => json_encode(['valid' => true, 'errors' => [], 'warnings' => []]),
            'compiler_manifest' => json_encode([]),
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('company_org_architectures')->where('id', $architectureId)->update(['published_version_id' => $versionId]);
    }

    public function test_removed_branch_requires_an_explicit_deactivation_decision(): void
    {
        $company = Company::create(['name' => 'Removal Plan Company', 'is_active' => true]);
        $branchId = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id, 'code' => 'OLD', 'name' => 'Old Branch',
            'site_type' => 'branch', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldGraph = [
            'nodes' => [['id' => 'company', 'type' => 'company'], ['id' => 'old-branch', 'type' => 'branch', 'entity_id' => $branchId, 'label' => 'Old Branch', 'data' => ['code' => 'OLD']]],
            'edges' => [['source' => 'company', 'target' => 'old-branch', 'type' => 'CONTAINS']],
        ];
        $newGraph = ['nodes' => [['id' => 'company', 'type' => 'company']], 'edges' => []];
        $this->publishBaseGraph($company, $oldGraph);

        $planner = app(OrganizationArchitecturePlanService::class);
        $plan = $planner->preview((int) $company->id, $newGraph);
        self::assertCount(1, $plan['nodes']['removed']);
        self::assertContains('deactivate', $plan['nodes']['removed'][0]['available_actions']);

        try {
            $planner->assertDecisions((int) $company->id, $plan, []);
            self::fail('Publishing a removed ERP record without a decision must be blocked.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('removal_decisions', $exception->errors());
        }

        $decisions = $planner->assertDecisions((int) $company->id, $plan, [
            ['node_id' => 'old-branch', 'action' => 'deactivate'],
        ]);
        $planner->applyDecisions((int) $company->id, 1, $decisions);
        self::assertDatabaseHas('branches', ['id' => $branchId, 'is_active' => false]);
    }

    public function test_branch_with_live_structural_dependencies_must_be_reassigned_not_deactivated(): void
    {
        $company = Company::create(['name' => 'Reassignment Plan Company', 'is_active' => true]);
        $oldBranch = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id, 'code' => 'OLD', 'name' => 'Old Branch',
            'site_type' => 'branch', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newBranch = (int) DB::table('branches')->insertGetId([
            'company_id' => $company->id, 'code' => 'NEW', 'name' => 'Replacement Branch',
            'site_type' => 'branch', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $warehouseId = (int) DB::table('warehouses')->insertGetId([
            'company_id' => $company->id, 'branch_id' => $oldBranch, 'code' => 'OLD-WH', 'name' => 'Old Warehouse',
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $oldGraph = [
            'nodes' => [
                ['id' => 'company', 'type' => 'company'],
                ['id' => 'old-branch', 'type' => 'branch', 'entity_id' => $oldBranch, 'label' => 'Old Branch', 'data' => ['code' => 'OLD']],
            ],
            'edges' => [['source' => 'company', 'target' => 'old-branch', 'type' => 'CONTAINS']],
        ];
        $newGraph = [
            'nodes' => [
                ['id' => 'company', 'type' => 'company'],
                ['id' => 'replacement', 'type' => 'branch', 'entity_id' => $newBranch, 'label' => 'Replacement Branch', 'data' => ['code' => 'NEW']],
            ],
            'edges' => [['source' => 'company', 'target' => 'replacement', 'type' => 'CONTAINS']],
        ];
        $this->publishBaseGraph($company, $oldGraph);

        $planner = app(OrganizationArchitecturePlanService::class);
        $plan = $planner->preview((int) $company->id, $newGraph);
        $proposal = $plan['nodes']['removed'][0];
        self::assertContains('reassign', $proposal['available_actions']);
        self::assertNotContains('deactivate', $proposal['available_actions']);

        $decisions = $planner->assertDecisions((int) $company->id, $plan, [
            ['node_id' => 'old-branch', 'action' => 'reassign', 'target_node_id' => 'replacement'],
        ]);
        $planner->applyDecisions((int) $company->id, 1, $decisions);

        self::assertDatabaseHas('warehouses', ['id' => $warehouseId, 'branch_id' => $newBranch]);
        self::assertDatabaseHas('branches', ['id' => $oldBranch, 'is_active' => false]);
        self::assertDatabaseHas('branches', ['id' => $newBranch, 'is_active' => true]);
    }
}
