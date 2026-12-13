<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\IndustryBlueprintRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class IndustryBlueprintController extends Controller
{
    public function index(Request $request, IndustryBlueprintRegistry $registry): JsonResponse
    {
        $filters = $request->validate([
            'industry' => ['sometimes', 'string', 'max:60'],
            'company_size' => ['sometimes', 'in:small,medium,large'],
        ]);

        $blueprints = $registry->all(
            isset($filters['industry']) ? $filters['industry'] : null,
            isset($filters['company_size']) ? $filters['company_size'] : null,
        );

        return response()->json([
            'schema_version' => '1.0',
            'blueprints' => $blueprints,
            'count' => count($blueprints),
        ])->header('Cache-Control', 'public, max-age=300, stale-while-revalidate=600');
    }

    public function show(string $code, IndustryBlueprintRegistry $registry): JsonResponse
    {
        $blueprint = $registry->find($code);
        abort_if($blueprint === null, 404, 'Industry blueprint not found.');

        return response()->json([
            'schema_version' => '1.0',
            'blueprint' => $blueprint,
        ])->header('Cache-Control', 'public, max-age=300, stale-while-revalidate=600');
    }
}
