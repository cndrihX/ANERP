<?php

namespace Database\Seeders;

use App\Services\IndustryBlueprintRegistry;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class IndustryBlueprintSeeder extends Seeder
{
    public function run(): void
    {
        $registry = app(IndustryBlueprintRegistry::class);
        foreach (config('industry_blueprints.catalogue', []) as $blueprint) {
            $result = $registry->validate($blueprint);
            if (!$result['valid']) {
                throw new RuntimeException('Packaged blueprint failed validation: ' . ($blueprint['blueprint_code'] ?? 'unknown'));
            }

            DB::table('industry_blueprints')->updateOrInsert(
                [
                    'blueprint_code' => $blueprint['blueprint_code'],
                    'version' => 1,
                ],
                [
                    'name' => $blueprint['name'],
                    'industry' => $blueprint['industry'],
                    'company_size' => $blueprint['company_size'],
                    'schema_version' => $blueprint['schema_version'],
                    'blueprint_json' => json_encode($blueprint, JSON_THROW_ON_ERROR),
                    'is_active' => true,
                    'updated_at' => now(),
                    'created_at' => now(),
                ],
            );
        }
    }
}
