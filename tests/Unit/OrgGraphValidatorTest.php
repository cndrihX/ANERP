<?php

namespace Tests\\Unit;

use App\\Domain\\Organization\\OrgGraphValidator;
use Tests\\TestCase;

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
                ['id'=>'finance','type'=>'department','label'=>'Finance','data'=>['code'=>'FIN','name'=>'Finance']],
                ['id'=>'ap','type'=>'sub_department','label'=>'Accounts Payable','data'=>['code'=>'FIN-AP','name'=>'Accounts Payable']],
            ],
            'edges' => [
                ['source'=>'company','target'=>'finance','type'=>'CONTAINS'],
                ['source'=>'finance','target'=>'ap','type'=>'CONTAINS'],
            ],
        ]);

        self::assertTrue($result['valid'], json_encode($result['errors']));
        self::assertSame([], $result['errors']);
    }
}
