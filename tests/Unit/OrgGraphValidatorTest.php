<?php

namespace Tests\Unit;

use App\Domain\Organization\OrgGraphValidator;
use Tests\TestCase;

final class OrgGraphValidatorTest extends TestCase
{
    public function test_rejects_duplicate_nodes_and_dangling_edges(): void
    {
        $result = (new OrgGraphValidator())->validate(1, [
            'nodes' => [
                ['id'=>'hq','type'=>'company','label'=>'HQ'],
                ['id'=>'hq','type'=>'company','label'=>'Duplicate'],
            ],
            'edges' => [['id'=>'bad','source'=>'hq','target'=>'missing','type'=>'CONTAINS']],
        ]);

        self::assertFalse($result['valid']);
        self::assertContains('DUPLICATE_NODE', array_column($result['errors'],'code'));
        self::assertContains('DANGLING_EDGE', array_column($result['errors'],'code'));
    }

    public function test_rejects_cycles_in_reporting_and_containment_relationships(): void
    {
        $result = (new OrgGraphValidator())->validate(1, [
            'nodes' => [
                ['id'=>'a','type'=>'employee'],
                ['id'=>'b','type'=>'employee'],
                ['id'=>'c','type'=>'department','data'=>['code'=>'FIN','name'=>'Finance']],
            ],
            'edges' => [
                ['source'=>'a','target'=>'b','type'=>'REPORTS_TO'],
                ['source'=>'b','target'=>'a','type'=>'ESCALATES_TO'],
                ['source'=>'c','target'=>'c','type'=>'CONTAINS'],
            ],
        ]);

        self::assertFalse($result['valid']);
        self::assertContains('RELATIONSHIP_CYCLE', array_column($result['errors'],'code'));
        self::assertContains('SELF_EDGE', array_column($result['errors'],'code'));
    }

    public function test_accepts_a_valid_company_department_graph(): void
    {
        $result = (new OrgGraphValidator())->validate(1, [
            'schema_version'=>1,
            'nodes' => [
                ['id'=>'company','type'=>'company','label'=>'Kumul Trade'],
                ['id'=>'hq','type'=>'headquarters','label'=>'Headquarters','data'=>['code'=>'HQ','name'=>'Headquarters']],
                ['id'=>'finance','type'=>'department','label'=>'Finance','data'=>['code'=>'FIN','name'=>'Finance']],
                ['id'=>'ap','type'=>'sub_department','label'=>'Accounts Payable','data'=>['code'=>'FIN-AP','name'=>'Accounts Payable']],
            ],
            'edges' => [
                ['source'=>'company','target'=>'hq','type'=>'CONTAINS'],
                ['source'=>'company','target'=>'finance','type'=>'CONTAINS'],
                ['source'=>'finance','target'=>'ap','type'=>'CONTAINS'],
            ],
        ]);

        self::assertTrue($result['valid'], json_encode($result['errors']));
        self::assertSame([], $result['errors']);
    }

    public function test_rejects_approval_route_cycles_and_invalid_endpoints(): void
    {
        $result = (new OrgGraphValidator())->validate(1, [
            'schema_version' => 1,
            'nodes' => [
                ['id' => 'r1', 'type' => 'role', 'label' => 'Approver A', 'data' => ['role_code' => 'approver_a']],
                ['id' => 'r2', 'type' => 'role', 'label' => 'Approver B', 'data' => ['role_code' => 'approver_b']],
                ['id' => 'br1', 'type' => 'branch', 'label' => 'Branch 1', 'data' => ['code' => 'BR1', 'name' => 'Branch 1']],
            ],
            'edges' => [
                ['id' => 'e1', 'source' => 'r1', 'target' => 'r2', 'type' => 'APPROVAL_ROUTE'],
                ['id' => 'e2', 'source' => 'r2', 'target' => 'r1', 'type' => 'APPROVAL_ROUTE'],
                ['id' => 'e3', 'source' => 'r1', 'target' => 'br1', 'type' => 'APPROVAL_ROUTE'],
            ],
        ]);

        self::assertFalse($result['valid']);
        self::assertContains('RELATIONSHIP_CYCLE', array_column($result['errors'], 'code'));
        self::assertContains('APPROVAL_ROUTE_ENDPOINT', array_column($result['errors'], 'code'));
    }

    public function test_rejects_invalid_limit_amounts_currencies_and_foreign_references(): void
    {
        $result = (new OrgGraphValidator())->validate(1, [
            'schema_version' => 1,
            'nodes' => [
                [
                    'id' => 'r1',
                    'type' => 'role',
                    'label' => 'Finance Lead',
                    'data' => [
                        'role_code' => 'finance_lead',
                        'amount_limit' => -50,
                        'currency' => 'INVALID',
                        'cost_center_id' => 999999,
                        'department_id' => 999999,
                        'employee_id' => 999999,
                        'finance_account_id' => 999999,
                    ],
                ],
            ],
            'edges' => [],
        ]);

        self::assertFalse($result['valid']);
        $codes = array_column($result['errors'], 'code');
        self::assertContains('INVALID_LIMIT_AMOUNT', $codes);
        self::assertContains('INVALID_CURRENCY', $codes);
        self::assertContains('CROSS_COMPANY_COST_CENTER', $codes);
        self::assertContains('CROSS_COMPANY_DEPARTMENT', $codes);
        self::assertContains('CROSS_COMPANY_EMPLOYEE', $codes);
        self::assertContains('CROSS_COMPANY_FINANCE_ACCOUNT', $codes);
    }

    public function test_rejects_finance_account_when_table_lacks_company_id(): void
    {
        \Illuminate\Support\Facades\Schema::dropIfExists('finance_accounts');
        \Illuminate\Support\Facades\Schema::create('finance_accounts', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        try {
            $accountId = \Illuminate\Support\Facades\DB::table('finance_accounts')->insertGetId([
                'name' => 'Unscoped GL Account',
            ]);

            $result = (new OrgGraphValidator())->validate(1, [
                'schema_version' => 1,
                'nodes' => [
                    [
                        'id' => 'r1',
                        'type' => 'role',
                        'label' => 'Finance Lead',
                        'data' => [
                            'role_code' => 'finance_lead',
                            'finance_account_id' => $accountId,
                        ],
                    ],
                ],
                'edges' => [],
            ]);

            self::assertFalse($result['valid']);
            self::assertContains('CROSS_COMPANY_FINANCE_ACCOUNT', array_column($result['errors'], 'code'));
        } finally {
            \Illuminate\Support\Facades\Schema::dropIfExists('finance_accounts');
        }
    }
}
