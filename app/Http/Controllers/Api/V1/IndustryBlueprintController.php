<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\IndustryBlueprintRegistry;
use App\Domain\Blueprint\IndustryBlueprintValidator;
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

    public function validateBlueprint(Request $request, IndustryBlueprintValidator $validator): JsonResponse
    {
        $input = $request->validate(['blueprint' => ['required', 'array']]);
        $result = $validator->validate($input['blueprint']);

        return response()->json([
            'valid' => $result['valid'],
            'errors' => $result['errors'],
        ], $result['valid'] ? 200 : 422)->header('Cache-Control', 'no-store');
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
