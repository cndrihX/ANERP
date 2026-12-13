<?php

namespace Tests\Feature;

use Tests\TestCase;

final class IndustryBlueprintCatalogueApiTest extends TestCase
{
    public function test_catalogue_returns_png_industry_and_size_variants(): void
    {
        $response = $this->getJson('/api/v1/blueprints');

        $response->assertOk()
            ->assertJsonPath('schema_version', '1.0')
            ->assertJsonPath('count', 30);

        $codes = collect($response->json('blueprints'))->pluck('blueprint_code');
        self::assertContains('RETAIL_SMALL', $codes->all());
        self::assertContains('MINING_LARGE', $codes->all());
        self::assertContains('BLANK_CANVAS_SMALL', $codes->all());
    }

    public function test_catalogue_can_filter_by_industry_and_size(): void
    {
        $response = $this->getJson('/api/v1/blueprints?industry=retail&company_size=medium');

        $response->assertOk()->assertJsonPath('count', 1);
        self::assertSame('retail', $response->json('blueprints.0.industry'));
        self::assertSame('medium', $response->json('blueprints.0.company_size'));
    }

    public function test_catalogue_rejects_invalid_size_filter(): void
    {
        $this->getJson('/api/v1/blueprints?company_size=huge')->assertUnprocessable();
    }
}
