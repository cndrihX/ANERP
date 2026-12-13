<?php

namespace App\Services;

use App\Domain\Blueprint\IndustryBlueprintValidator;
use App\Models\IndustryBlueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class IndustryBlueprintRegistry
{
    public function __construct(private readonly IndustryBlueprintValidator $validator)
    {
    }

    /** @return list<array<string, mixed>> */
    public function all(?string $industry = null, ?string $companySize = null): array
    {
        $catalogue = config('industry_blueprints.catalogue', []);

        if (Schema::hasTable('industry_blueprints')) {
            $records = IndustryBlueprint::query()
                ->where('is_active', true)
                ->orderBy('industry')
                ->orderBy('company_size')
                ->orderByDesc('version')
                ->get()
                ->unique('blueprint_code');

            // Published records override packaged defaults by stable code.
            // Unpublished/unseeded defaults remain visible, so publishing one
            // custom revision cannot accidentally hide the rest of the PNG set.
            $byCode = collect($catalogue)->keyBy('blueprint_code');
            foreach ($records as $record) {
                $byCode->put($record->blueprint_code, $record->blueprint_json);
            }
            $catalogue = $byCode->values()->all();
        }

        return array_values(array_filter($catalogue, static function (array $item) use ($industry, $companySize): bool {
            return ($industry === null || ($item['industry'] ?? null) === $industry)
                && ($companySize === null || ($item['company_size'] ?? null) === $companySize);
        }));
    }

    public function find(string $code): ?array
    {
        foreach ($this->all() as $blueprint) {
            if (($blueprint['blueprint_code'] ?? null) === $code) return $blueprint;
        }

        return null;
    }

    public function validate(array $blueprint): array
    {
        return $this->validator->validate($blueprint);
    }

    public function assertValid(array $blueprint): void
    {
        $result = $this->validate($blueprint);
        if (!$result['valid']) {
            throw new RuntimeException('Invalid industry blueprint: ' . implode('; ', array_column($result['errors'], 'message')));
        }
    }
}
