<?php

namespace App\Domain\Blueprint;

final class IndustryBlueprintValidator
{
    private const INDUSTRIES = [
        'technology', 'mining', 'healthcare', 'retail', 'distribution',
        'manufacturing', 'media', 'law', 'government', 'blank_canvas',
    ];

    private const SIZES = ['small', 'medium', 'large'];

    private const NODE_TYPES = [
        'company', 'headquarters', 'branch', 'retail_store', 'warehouse',
        'department', 'sub_department', 'cost_center', 'role', 'employee', 'user',
    ];

    private const EDGE_TYPES = [
        'CONTAINS', 'REPORTS_TO', 'ESCALATES_TO', 'APPROVAL_ROUTE',
        'TRANSFER_ROUTE', 'ASSIGNED_TO',
    ];

    /** @return array{valid: bool, errors: list<array{code:string,message:string}>} */
    public function validate(array $blueprint): array
    {
        $errors = [];
        foreach ([
            'schema_version' => '1.0',
            'country' => 'PG',
        ] as $key => $expected) {
            if (($blueprint[$key] ?? null) !== $expected) {
                $errors[] = ['code' => 'INVALID_' . strtoupper($key), 'message' => "Blueprint {$key} must be {$expected}."];
            }
        }

        if (!is_string($blueprint['blueprint_code'] ?? null) || !preg_match('/^[A-Z0-9_]{3,80}$/', $blueprint['blueprint_code'])) {
            $errors[] = ['code' => 'INVALID_BLUEPRINT_CODE', 'message' => 'Blueprint code must contain 3–80 uppercase letters, digits or underscores.'];
        }
        if (!in_array($blueprint['industry'] ?? null, self::INDUSTRIES, true)) {
            $errors[] = ['code' => 'INVALID_INDUSTRY', 'message' => 'Blueprint industry is not supported.'];
        }
        if (!in_array($blueprint['company_size'] ?? null, self::SIZES, true)) {
            $errors[] = ['code' => 'INVALID_COMPANY_SIZE', 'message' => 'Company size must be small, medium or large.'];
        }

        $organization = $blueprint['organization'] ?? null;
        $nodes = is_array($organization) ? ($organization['nodes'] ?? null) : null;
        $edges = is_array($organization) ? ($organization['edges'] ?? null) : null;
        if (!is_array($nodes) || !array_is_list($nodes) || !is_array($edges) || !array_is_list($edges)) {
            $errors[] = ['code' => 'INVALID_ORGANIZATION_GRAPH', 'message' => 'Organization must contain node and edge lists.'];
            return ['valid' => false, 'errors' => $errors];
        }

        $ids = [];
        $companyRoots = 0;
        foreach ($nodes as $node) {
            if (!is_array($node) || !is_string($node['id'] ?? null) || trim($node['id']) === '') {
                $errors[] = ['code' => 'INVALID_NODE', 'message' => 'Every node must have a non-empty string id.'];
                continue;
            }
            $id = $node['id'];
            if (isset($ids[$id])) {
                $errors[] = ['code' => 'DUPLICATE_NODE', 'message' => "Node id {$id} is duplicated."];
            }
            $ids[$id] = true;
            if (!in_array($node['type'] ?? null, self::NODE_TYPES, true)) {
                $errors[] = ['code' => 'INVALID_NODE_TYPE', 'message' => "Node {$id} has an unsupported type."];
            }
            if (($node['type'] ?? null) === 'company') {
                $companyRoots++;
            }
        }

        if ($companyRoots !== 1) {
            $errors[] = ['code' => 'COMPANY_ROOT_COUNT', 'message' => 'Blueprint organization must contain exactly one company root.'];
        }

        foreach ($edges as $edge) {
            if (!is_array($edge) || !in_array($edge['type'] ?? null, self::EDGE_TYPES, true)) {
                $errors[] = ['code' => 'INVALID_EDGE', 'message' => 'Every edge must have a supported relationship type.'];
                continue;
            }
            $source = $edge['source'] ?? null;
            $target = $edge['target'] ?? null;
            if (!is_string($source) || !isset($ids[$source]) || !is_string($target) || !isset($ids[$target])) {
                $errors[] = ['code' => 'DANGLING_EDGE', 'message' => 'Every edge source and target must reference an existing node.'];
            }
            if ($source === $target) {
                $errors[] = ['code' => 'SELF_EDGE', 'message' => 'An organization relationship cannot point to itself.'];
            }
        }

        return ['valid' => $errors === [], 'errors' => $errors];
    }
}
