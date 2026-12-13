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
        if (Schema::hasTable('industry_blueprints')) {
            $query = IndustryBlueprint::query()->where('is_active', true);
            if ($industry !== null) $query->where('industry', $industry);
            if ($companySize !== null) $query->where('company_size', $companySize);

            $records = $query->orderBy('industry')->orderBy('company_size')->orderByDesc('version')->get()
                ->unique('blueprint_code')
                ->values();

            if ($records->isNotEmpty()) {
                return $records->map(fn (IndustryBlueprint $record): array => $record->blueprint_json)->all();
            }
        }

        $catalogue = config('industry_blueprints.catalogue', []);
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
