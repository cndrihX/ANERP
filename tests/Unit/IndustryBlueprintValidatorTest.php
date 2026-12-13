<?php

namespace Tests\Unit;

use App\Domain\Blueprint\IndustryBlueprintValidator;
use Tests\TestCase;

final class IndustryBlueprintValidatorTest extends TestCase
{
    public function test_all_packaged_industry_and_size_defaults_validate(): void
    {
        $validator = new IndustryBlueprintValidator();
        $catalogue = config('industry_blueprints.catalogue', []);

        self::assertCount(30, $catalogue);
        foreach ($catalogue as $blueprint) {
            $result = $validator->validate($blueprint);
            self::assertTrue($result['valid'], ($blueprint['blueprint_code'] ?? 'unknown') . ': ' . json_encode($result['errors']));
        }
    }

    public function test_accepts_a_valid_png_blueprint(): void
    {
        $result = (new IndustryBlueprintValidator())->validate([
            'schema_version' => '1.0',
            'blueprint_code' => 'PNG_RETAIL_SMALL',
            'industry' => 'retail',
            'company_size' => 'small',
            'country' => 'PG',
            'organization' => [
                'nodes' => [
                    ['id' => 'company', 'type' => 'company'],
                    ['id' => 'hq', 'type' => 'headquarters'],
                ],
                'edges' => [
                    ['source' => 'company', 'target' => 'hq', 'type' => 'CONTAINS'],
                ],
            ],
        ]);

        self::assertTrue($result['valid'], json_encode($result['errors']));
    }

    public function test_rejects_duplicate_and_dangling_graph_references(): void
    {
        $result = (new IndustryBlueprintValidator())->validate([
            'schema_version' => '1.0',
            'blueprint_code' => 'PNG_RETAIL_SMALL',
            'industry' => 'retail',
            'company_size' => 'small',
            'country' => 'PG',
            'organization' => [
                'nodes' => [
                    ['id' => 'company', 'type' => 'company'],
                    ['id' => 'company', 'type' => 'company'],
                ],
                'edges' => [
                    ['source' => 'company', 'target' => 'missing', 'type' => 'CONTAINS'],
                ],
            ],
        ]);

        self::assertFalse($result['valid']);
        $codes = array_column($result['errors'], 'code');
        self::assertContains('DUPLICATE_NODE', $codes);
        self::assertContains('DANGLING_EDGE', $codes);
    }

    public function test_rejects_unknown_industry_and_multiple_company_roots(): void
    {
        $result = (new IndustryBlueprintValidator())->validate([
            'schema_version' => '1.0',
            'blueprint_code' => 'PNG_CUSTOM',
            'industry' => 'unregistered',
            'company_size' => 'small',
            'country' => 'PG',
            'organization' => [
                'nodes' => [
                    ['id' => 'company-1', 'type' => 'company'],
                    ['id' => 'company-2', 'type' => 'company'],
                ],
                'edges' => [],
            ],
        ]);

        self::assertFalse($result['valid']);
        $codes = array_column($result['errors'], 'code');
        self::assertContains('INVALID_INDUSTRY', $codes);
        self::assertContains('COMPANY_ROOT_COUNT', $codes);
    }
}
