<?php

namespace App\Services;

use App\Domain\Organization\OrgGraphValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class OrganizationArchitectureService
{
    public function __construct(private readonly OrgGraphValidator $validator) {}

    public function load(int $companyId): array
    {
        $row = DB::table('company_org_architectures')->where('company_id', $companyId)->first();
        if (!$row) {
            $graph = $this->starterGraph($companyId);
            DB::table('company_org_architectures')->insert([
                'company_id' => $companyId,
                'draft_graph' => json_encode($graph, JSON_THROW_ON_ERROR),
                'revision' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return ['graph' => $graph, 'revision' => 1, 'published_version_id' => null];
        }

        $graph = is_array($row->draft_graph)
            ? $row->draft_graph
            : (json_decode((string) $row->draft_graph, true) ?: []);
        $graph = $this->upgradeLegacyGraph($companyId, $graph);
        $revision = (int) $row->revision;
        if ($graph !== (is_array($row->draft_graph) ? $row->draft_graph : (json_decode((string) $row->draft_graph, true) ?: []))) {
            $revision++;
            DB::table('company_org_architectures')->where('id', $row->id)->update([
                'draft_graph' => json_encode($graph, JSON_THROW_ON_ERROR),
                'revision' => $revision,
                'updated_at' => now(),
            ]);
        }

        return [
            'graph' => $graph,
            'revision' => $revision,
            'published_version_id' => $row->published_version_id,
        ];
    }

    private function upgradeLegacyGraph(int $companyId, array $graph): array
    {
        $graph['schema_version'] = (int) ($graph['schema_version'] ?? 1);
        $graph['nodes'] = is_array($graph['nodes'] ?? null) ? $graph['nodes'] : [];
        $graph['edges'] = is_array($graph['edges'] ?? null) ? $graph['edges'] : [];

        $company = DB::table('companies')->where('id', $companyId)->first();
        $root = null;
        foreach ($graph['nodes'] as $node) {
            if (($node['type'] ?? '') === 'company') {
                $root = $node;
                break;
            }
        }
        if (!$root) {
            $root = [
                'id' => 'company-' . $companyId,
                'type' => 'company',
                'label' => $company?->name ?? 'Company',
                'position' => ['x' => 520, 'y' => 55],
                'data' => [],
            ];
            $graph['nodes'][] = $root;
        }

        $headquarters = null;
        foreach ($graph['nodes'] as &$node) {
            if (($node['type'] ?? '') === 'headquarters') {
                $headquarters = $node;
                break;
            }
            if (($node['type'] ?? '') === 'branch'
                && strtoupper((string) ($node['data']['code'] ?? $node['code'] ?? '')) === 'HQ') {
                $node['type'] = 'headquarters';
                $headquarters = $node;
                break;
            }
        }
        unset($node);

        if (!$headquarters) {
            $usedCodes = [];
            foreach ($graph['nodes'] as $node) {
                $code = strtoupper((string) ($node['data']['code'] ?? $node['code'] ?? ''));
                if ($code !== '') $usedCodes[] = $code;
            }
            $hqCode = in_array('HQ', $usedCodes, true) ? 'HEADQUARTERS' : 'HQ';
            $headquarters = [
                'id' => 'headquarters-' . $companyId,
                'type' => 'headquarters',
                'label' => 'Headquarters',
                'position' => ['x' => 520, 'y' => 230],
                'data' => ['code' => $hqCode, 'name' => 'Headquarters'],
            ];
            $graph['nodes'][] = $headquarters;
        }

        $rootId = (string) $root['id'];
        $headquartersId = (string) $headquarters['id'];
        $hasHeadquartersEdge = false;
        foreach ($graph['edges'] as $edge) {
            if (($edge['type'] ?? '') === 'CONTAINS'
                && (string) ($edge['source'] ?? '') === $rootId
                && (string) ($edge['target'] ?? '') === $headquartersId) {
                $hasHeadquartersEdge = true;
                break;
            }
        }
        if (!$hasHeadquartersEdge) {
            $graph['edges'][] = [
                'id' => 'edge-' . $headquartersId,
                'source' => $rootId,
                'target' => $headquartersId,
                'type' => 'CONTAINS',
            ];
        }

        return $graph;
    }

    public function saveDraft(int $companyId, int $userId, int $revision, array $graph): array
    {
        $validation = $this->validator->validate($companyId,$graph);
        if (!$validation['valid']) throw ValidationException::withMessages(['graph'=>$validation['errors'][0]['message']]);
        $updated = DB::table('company_org_architectures')->where('company_id',$companyId)->where('revision',$revision)->update([
            'draft_graph'=>json_encode($graph,JSON_THROW_ON_ERROR),'revision'=>DB::raw('revision + 1'),
            'updated_by'=>$userId,'updated_at'=>now(),
        ]);
        if (!$updated) throw ValidationException::withMessages(['revision'=>'The architecture changed in another session. Reload before saving.']);
        return $this->load($companyId);
    }

    public function validateGraph(int $companyId, array $graph): array
    {
        return $this->validator->validate($companyId,$graph);
    }

    public function preview(int $companyId, array $graph): array
    {
        $validation = $this->validator->validate($companyId, $graph);
        $plan = app(\App\Domain\Organization\OrganizationArchitecturePlanService::class)->preview($companyId, $graph);

        return ['validation' => $validation, 'plan' => $plan];
    }

    public function publish(int $companyId, int $userId, int $revision, array $graph, array $removalDecisions = []): array
    {
        app(\App\Services\LicenseEntitlementGuard::class)->assertGraphForRequest(request(), $graph);
        $validation = $this->validator->validate($companyId,$graph);
        if (!$validation['valid']) throw ValidationException::withMessages(['graph'=>$validation['errors'][0]['message']]);

        return DB::transaction(function () use ($companyId,$userId,$revision,$graph,$validation,$removalDecisions): array {
            $architecture = DB::table('company_org_architectures')->where('company_id',$companyId)->lockForUpdate()->first();
            abort_unless($architecture && (int)$architecture->revision === $revision,409,'The draft changed. Reload and preview again.');
            $planner = app(\App\Domain\Organization\OrganizationArchitecturePlanService::class);
            $plan = $planner->preview($companyId, $graph);
            $normalizedDecisions = $planner->assertDecisions($companyId, $plan, $removalDecisions);
            $manifest = $this->compileEntities($companyId,$userId,$graph);
            $manifest['removed_nodes'] = $planner->applyDecisions($companyId, $userId, $normalizedDecisions);
            $version = (int)DB::table('company_org_architecture_versions')->where('company_id',$companyId)->max('version_number') + 1;
            $versionId = DB::table('company_org_architecture_versions')->insertGetId([
                'company_id'=>$companyId,'version_number'=>$version,'schema_version'=>1,
                'graph_json'=>json_encode($graph,JSON_THROW_ON_ERROR),
                'validation_report'=>json_encode($validation,JSON_THROW_ON_ERROR),
                'compiler_manifest'=>json_encode($manifest,JSON_THROW_ON_ERROR),
                'published_by'=>$userId,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            DB::table('company_org_architectures')->where('id',$architecture->id)->update([
                'published_version_id'=>$versionId,'updated_by'=>$userId,'updated_at'=>now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id'=>$companyId,'user_id'=>$userId,'event'=>'COMPANY ORGANIZATION ARCHITECTURE PUBLISHED',
                'auditable_type'=>'company_org_architecture_versions','auditable_id'=>$versionId,
                'before_data'=>null,'after_data'=>json_encode(['version'=>$version,'manifest'=>$manifest],JSON_THROW_ON_ERROR),
                'ip_address'=>request()->ip(),'created_at'=>now(),
            ]);
            return ['version_id'=>$versionId,'version_number'=>$version,'manifest'=>$manifest,'validation'=>$validation];
        });
    }

    public function versions(int $companyId): array
    {
        return DB::table('company_org_architecture_versions')
            ->where('company_id', $companyId)
            ->orderByDesc('version_number')
            ->limit(100)
            ->get(['id', 'version_number', 'schema_version', 'published_by', 'published_at', 'created_at'])
            ->map(static fn (object $row): array => [
                'id' => (int) $row->id,
                'version_number' => (int) $row->version_number,
                'schema_version' => (int) $row->schema_version,
                'published_by' => $row->published_by === null ? null : (int) $row->published_by,
                'published_at' => $row->published_at,
                'created_at' => $row->created_at,
            ])
            ->all();
    }

    public function reverseDiff(int $companyId, int $targetVersionId, ?int $fromVersionId = null): array
    {
        $targetRow = DB::table('company_org_architecture_versions')
            ->where('company_id', $companyId)
            ->where('id', $targetVersionId)
            ->first();
        abort_unless($targetRow !== null, 404, 'Target architecture version was not found for this company.');

        if ($fromVersionId !== null) {
            $fromRow = DB::table('company_org_architecture_versions')
                ->where('company_id', $companyId)
                ->where('id', $fromVersionId)
                ->first();
            abort_unless($fromRow !== null, 404, 'Baseline architecture version was not found for this company.');
            $currentGraph = $this->decodeGraph($fromRow->graph_json);
            $baselineVersionId = (int) $fromRow->id;
        } else {
            $state = $this->load($companyId);
            $currentGraph = $state['graph'];
            $baselineVersionId = $state['published_version_id'] !== null ? (int) $state['published_version_id'] : null;
        }

        $targetGraph = $this->decodeGraph($targetRow->graph_json);

        $currentNodes = [];
        foreach (($currentGraph['nodes'] ?? []) as $node) {
            if (isset($node['id'])) $currentNodes[(string) $node['id']] = $node;
        }
        $targetNodes = [];
        foreach (($targetGraph['nodes'] ?? []) as $node) {
            if (isset($node['id'])) $targetNodes[(string) $node['id']] = $node;
        }

        $currentEdges = [];
        foreach (($currentGraph['edges'] ?? []) as $idx => $edge) {
            $key = (string) ($edge['id'] ?? (($edge['type'] ?? 'EDGE').':'.($edge['source'] ?? '').'->'.($edge['target'] ?? '').'#'.$idx));
            $currentEdges[$key] = $edge;
        }
        $targetEdges = [];
        foreach (($targetGraph['edges'] ?? []) as $idx => $edge) {
            $key = (string) ($edge['id'] ?? (($edge['type'] ?? 'EDGE').':'.($edge['source'] ?? '').'->'.($edge['target'] ?? '').'#'.$idx));
            $targetEdges[$key] = $edge;
        }

        $nodesToAdd = array_values(array_diff_key($targetNodes, $currentNodes));
        $nodesToRemove = array_values(array_diff_key($currentNodes, $targetNodes));
        $nodesToModify = [];
        foreach (array_intersect_key($targetNodes, $currentNodes) as $id => $targetNode) {
            if ($currentNodes[$id] !== $targetNode) {
                $nodesToModify[] = ['before' => $currentNodes[$id], 'after' => $targetNode];
            }
        }

        $edgesToAdd = array_values(array_diff_key($targetEdges, $currentEdges));
        $edgesToRemove = array_values(array_diff_key($currentEdges, $targetEdges));
        $edgesToModify = [];
        foreach (array_intersect_key($targetEdges, $currentEdges) as $key => $targetEdge) {
            if ($currentEdges[$key] !== $targetEdge) {
                $edgesToModify[] = ['before' => $currentEdges[$key], 'after' => $targetEdge];
            }
        }

        return [
            'company_id' => $companyId,
            'from_version_id' => $baselineVersionId,
            'to_version_id' => (int) $targetRow->id,
            'to_version_number' => (int) $targetRow->version_number,
            'nodes' => [
                'added' => $nodesToAdd,
                'removed' => $nodesToRemove,
                'modified' => $nodesToModify,
            ],
            'edges' => [
                'added' => $edgesToAdd,
                'removed' => $edgesToRemove,
                'modified' => $edgesToModify,
            ],
        ];
    }

    public function previewRestore(int $companyId, int $targetVersionId): array
    {
        $targetRow = DB::table('company_org_architecture_versions')
            ->where('company_id', $companyId)
            ->where('id', $targetVersionId)
            ->first();
        abort_unless($targetRow !== null, 404, 'Target architecture version was not found for this company.');

        $graph = $this->decodeGraph($targetRow->graph_json);
        $validation = $this->validator->validate($companyId, $graph);
        if (!$validation['valid']) {
            throw ValidationException::withMessages(['graph' => $validation['errors'][0]['message']]);
        }

        $plan = app(\App\Domain\Organization\OrganizationArchitecturePlanService::class)
            ->preview($companyId, $graph);

        return [
            'target_version_id' => (int) $targetRow->id,
            'target_version_number' => (int) $targetRow->version_number,
            'validation' => $validation,
            'plan' => $plan,
        ];
    }

    public function restoreVersion(
        int $companyId,
        int $userId,
        int $targetVersionId,
        array $removalDecisions = []
    ): array
    {
        return DB::transaction(function () use ($companyId, $userId, $targetVersionId, $removalDecisions): array {
            $architecture = DB::table('company_org_architectures')
                ->where('company_id', $companyId)
                ->lockForUpdate()
                ->first();
            abort_unless($architecture !== null, 404, 'Organization architecture record not found.');

            $targetRow = DB::table('company_org_architecture_versions')
                ->where('company_id', $companyId)
                ->where('id', $targetVersionId)
                ->first();
            abort_unless($targetRow !== null, 404, 'Target architecture version was not found for this company.');

            $restoredGraph = $this->decodeGraph($targetRow->graph_json);
            app(\App\Services\LicenseEntitlementGuard::class)->assertGraphForRequest(request(), $restoredGraph);
            $validation = $this->validator->validate($companyId, $restoredGraph);
            if (!$validation['valid']) {
                throw ValidationException::withMessages(['graph' => $validation['errors'][0]['message']]);
            }

            $diff = $this->reverseDiff($companyId, $targetVersionId, $architecture->published_version_id !== null ? (int) $architecture->published_version_id : null);
            $planner = app(\App\Domain\Organization\OrganizationArchitecturePlanService::class);
            // The active published graph is the source of removals. Every ERP
            // record absent from the restored snapshot must pass the same
            // retain/reassign/deactivate dependency-aware decision gate as publish.
            $restorePlan = $planner->preview($companyId, $restoredGraph);
            $normalizedDecisions = $planner->assertDecisions($companyId, $restorePlan, $removalDecisions);
            $manifest = $this->compileEntities($companyId, $userId, $restoredGraph);
            $manifest['removed_nodes'] = $planner->applyDecisions($companyId, $userId, $normalizedDecisions);
            $nextVersionNumber = (int) DB::table('company_org_architecture_versions')
                ->where('company_id', $companyId)
                ->max('version_number') + 1;

            $newVersionId = DB::table('company_org_architecture_versions')->insertGetId([
                'company_id' => $companyId,
                'version_number' => $nextVersionNumber,
                'schema_version' => (int) ($targetRow->schema_version ?? 1),
                'graph_json' => json_encode($restoredGraph, JSON_THROW_ON_ERROR),
                'validation_report' => json_encode($validation, JSON_THROW_ON_ERROR),
                'compiler_manifest' => json_encode($manifest, JSON_THROW_ON_ERROR),
                'published_by' => $userId,
                'published_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('company_org_architectures')->where('id', $architecture->id)->update([
                'draft_graph' => json_encode($restoredGraph, JSON_THROW_ON_ERROR),
                'published_version_id' => $newVersionId,
                'revision' => DB::raw('revision + 1'),
                'updated_by' => $userId,
                'updated_at' => now(),
            ]);

            DB::table('audit_events')->insert([
                'company_id' => $companyId,
                'user_id' => $userId,
                'event' => 'COMPANY ORGANIZATION ARCHITECTURE RESTORED',
                'auditable_type' => 'company_org_architecture_versions',
                'auditable_id' => $newVersionId,
                'before_data' => json_encode([
                    'previous_published_version_id' => $architecture->published_version_id,
                    'previous_revision' => (int) $architecture->revision,
                ], JSON_THROW_ON_ERROR),
                'after_data' => json_encode([
                    'restored_from_version_id' => (int) $targetRow->id,
                    'restored_from_version_number' => (int) $targetRow->version_number,
                    'new_version_id' => $newVersionId,
                    'new_version_number' => $nextVersionNumber,
                    'manifest' => $manifest,
                ], JSON_THROW_ON_ERROR),
                'ip_address' => request()->ip(),
                'created_at' => now(),
            ]);

            return [
                'version_id' => $newVersionId,
                'version_number' => $nextVersionNumber,
                'restored_from_version_id' => (int) $targetRow->id,
                'restored_from_version_number' => (int) $targetRow->version_number,
                'diff' => $diff,
                'manifest' => $manifest,
                'validation' => $validation,
            ];
        });
    }

    private function decodeGraph(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        $decoded = json_decode((string) $raw, true);
        return is_array($decoded) ? $decoded : ['schema_version' => 1, 'nodes' => [], 'edges' => []];
    }

    private function compileEntities(int $companyId, int $userId, array $graph): array
    {
        $manifest = ['created'=>[],'updated'=>[],'unchanged'=>[],'deferred'=>[]];
        $nodeIds = [];
        foreach ($graph['nodes'] as $node) $nodeIds[$node['id']] = $node;
        $orderedNodes = $graph['nodes'];
        $priority = ['branch'=>0,'headquarters'=>0,'retail_store'=>0,'warehouse'=>1,'department'=>2,'sub_department'=>2,'cost_center'=>3,'role'=>4];
        $depth = function (string $id, array $seen = []) use (&$depth, $nodeIds, $graph): int {
            if (isset($seen[$id])) return 0;
            $seen[$id] = true;
            foreach ($graph['edges'] as $edge) {
                if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $id) {
                    $parent = $nodeIds[$edge['source']] ?? null;
                    if ($parent && in_array($parent['type'] ?? '', ['department','sub_department'], true)) return 1 + $depth((string)$parent['id'], $seen);
                }
            }
            return 0;
        };
        usort($orderedNodes, static function (array $a, array $b) use ($priority, $depth): int {
            $rank = ($priority[$a['type']] ?? 9) <=> ($priority[$b['type']] ?? 9);
            return $rank !== 0 ? $rank : (($a['type'] === 'department' || $a['type'] === 'sub_department') ? ($depth((string)$a['id']) <=> $depth((string)$b['id'])) : 0);
        });
        foreach ($orderedNodes as $node) {
            $type = $node['type'];
            $data = $node['data'] ?? $node;
            $entityId = $node['entity_id'] ?? null;
            if (in_array($type,['branch','headquarters','retail_store'],true)) {
                $code=strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name=trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $existing=DB::table('branches')->where('company_id',$companyId)->where('code',$code)->first();
                $values=['code'=>$code,'name'=>$name,'province'=>$data['province'] ?? null,'district'=>$data['district'] ?? null,
                    'address'=>$data['address'] ?? null,'site_type'=>$type === 'retail_store' ? 'retail_store' : ($type === 'headquarters' ? 'headquarters' : 'branch'),'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('branches')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('branches')->insertGetId($values+['company_id'=>$companyId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } elseif ($type === 'warehouse') {
                $code=strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name=trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $branchId=$data['branch_id'] ?? null;
                if (!$branchId) foreach ($graph['edges'] as $edge) {
                    if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $node['id']) {
                        $parent=$nodeIds[$edge['source']] ?? null;
                        if ($parent && in_array($parent['type'],['branch','retail_store'],true)) {
                            $parentCode=strtoupper((string)($parent['data']['code'] ?? $parent['code'] ?? ''));
                            $branchId=DB::table('branches')->where('company_id',$companyId)->where('code',$parentCode)->value('id');
                        }
                    }
                }
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Warehouse {$code} references a branch outside the active company."]);
                }
                $existing=DB::table('warehouses')->where('company_id',$companyId)->where('code',$code)->first();
                $values=['name'=>$name,'branch_id'=>$branchId,'location'=>$data['location'] ?? null,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('warehouses')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('warehouses')->insertGetId($values+['company_id'=>$companyId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } elseif (in_array($type,['department','sub_department'],true)) {
                $code = strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name = trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $parentId = null;
                foreach ($graph['edges'] as $edge) {
                    if (($edge['type'] ?? '') === 'CONTAINS' && ($edge['target'] ?? null) === $node['id']) {
                        $parentNode = $nodeIds[$edge['source']] ?? null;
                        if ($parentNode && in_array($parentNode['type'],['department','sub_department'],true)) {
                            $parentCode = strtoupper((string)($parentNode['data']['code'] ?? $parentNode['code'] ?? ''));
                            $parentId = DB::table('company_departments')->where('company_id',$companyId)->where('code',$parentCode)->value('id');
                        }
                    }
                }
                $branchId = $data['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Department {$code} references a branch outside the active company."]);
                }
                if ($parentId !== null && !DB::table('company_departments')->where('company_id',$companyId)->where('id',$parentId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Department {$code} references a parent outside the active company."]);
                }
                $existing = DB::table('company_departments')->where('company_id',$companyId)->where('code',$code)->first();
                $values = ['code'=>$code,'name'=>$name,'parent_id'=>$parentId,'branch_id'=>$branchId,'description'=>$data['description'] ?? null,'node_color'=>$data['color'] ?? null,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('company_departments')->where('id',$existing->id)->update($values);
                    $entityId = $existing->id; $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$entityId];
                } else {
                    $entityId = DB::table('company_departments')->insertGetId($values + ['company_id'=>$companyId,'created_by'=>$userId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$entityId];
                }
            } elseif ($type === 'cost_center') {
                $code = strtoupper(trim((string)($data['code'] ?? $node['code'] ?? '')));
                $name = trim((string)($data['name'] ?? $node['label'] ?? ''));
                if ($code === '' || $name === '') continue;
                $branchId = $data['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>"Cost centre {$code} references a branch outside the active company."]);
                }
                $existing = DB::table('company_cost_centers')->where('company_id',$companyId)->where('code',$code)->first();
                $values = ['name'=>$name,'branch_id'=>$branchId,'is_active'=>true,'updated_at'=>now()];
                if ($existing) {
                    DB::table('company_cost_centers')->where('id',$existing->id)->update($values);
                    $manifest['updated'][]=['type'=>$type,'code'=>$code,'id'=>$existing->id];
                } else {
                    $id=DB::table('company_cost_centers')->insertGetId($values+['company_id'=>$companyId,'created_by'=>$userId,'created_at'=>now()]);
                    $manifest['created'][]=['type'=>$type,'code'=>$code,'id'=>$id];
                }
            } elseif (!in_array($type, ['role','employee','user'], true)) {
                $manifest['deferred'][]=['type'=>$type,'node'=>$node['id'],'reason'=>'This node type is preserved in the version snapshot but has no compiler mapping yet.'];
            }
        }
        $this->compileAssignments($companyId, $userId, $graph, $nodeIds, $manifest);
        $this->compileApprovalRoutes($companyId, $userId, $graph, $nodeIds, $manifest);
        $manifest['workflows'] = app(\App\Domain\Organization\OrganizationWorkflowCompiler::class)
            ->compile($companyId, $userId, $graph);
        return $manifest;
    }

    private function compileApprovalRoutes(int $companyId, int $actorUserId, array $graph, array $nodeIds, array &$manifest): void
    {
        foreach ($graph['edges'] as $edge) {
            if (($edge['type'] ?? '') !== 'APPROVAL_ROUTE') continue;
            $source = $nodeIds[$edge['source']] ?? null;
            $target = $nodeIds[$edge['target']] ?? null;
            if (!$source || !$target) continue;

            $data = is_array($edge['data'] ?? null) ? $edge['data'] : [];
            $sourceRoleCode = ($source['type'] ?? '') === 'role'
                ? strtolower(trim((string) ($source['data']['role_code'] ?? $source['data']['code'] ?? '')))
                : null;
            $targetRoleCode = ($target['type'] ?? '') === 'role'
                ? strtolower(trim((string) ($target['data']['role_code'] ?? $target['data']['code'] ?? '')))
                : null;

            $limitAmount = $data['amount_limit'] ?? $data['max_amount'] ?? null;
            if ($limitAmount !== null && $limitAmount !== '' && is_numeric($limitAmount) && Schema::hasTable('company_org_approval_limits')) {
                $moduleKey = trim((string) ($data['module_key'] ?? '*'));
                $submoduleKey = trim((string) ($data['submodule_key'] ?? '*'));
                $actionKey = trim((string) ($data['action_key'] ?? '*'));
                $currency = strtoupper(trim((string) ($data['currency'] ?? $data['currency_code'] ?? 'PGK')));
                $roleCode = $sourceRoleCode ?: ($targetRoleCode ?: null);
                $employeeId = ($source['type'] ?? '') === 'employee' && !empty($source['entity_id']) ? (int) $source['entity_id'] : null;

                DB::table('company_org_approval_limits')->updateOrInsert(
                    [
                        'company_id' => $companyId,
                        'role_code' => $roleCode,
                        'employee_id' => $employeeId,
                        'module_key' => $moduleKey,
                        'submodule_key' => $submoduleKey,
                        'action_key' => $actionKey,
                        'currency' => $currency,
                    ],
                    [
                        'amount_limit' => (float) $limitAmount,
                        'is_active' => true,
                        'org_graph_managed' => true,
                        'updated_by' => $actorUserId,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
            }

            $manifest['updated'][] = [
                'type' => 'approval_route',
                'source' => (string) $edge['source'],
                'target' => (string) $edge['target'],
                'source_role_code' => $sourceRoleCode,
                'target_role_code' => $targetRoleCode,
            ];
        }
    }

    private function compileAssignments(int $companyId, int $actorUserId, array $graph, array $nodeIds, array &$manifest): void
    {
        $actorMembership = DB::table('company_user')->where('company_id',$companyId)->where('user_id',$actorUserId)->where('is_active',true)->first();
        if (!$actorMembership) throw ValidationException::withMessages(['graph'=>'Publishing user has no active company membership.']);
        $actorRole = (string)$actorMembership->role_code;
        $actorRoleCodes = app(\App\Services\CompanyUserRoleService::class)->roleCodes(
            $companyId,
            $actorUserId,
            $actorRole,
            $actorMembership->branch_id === null ? null : (int) $actorMembership->branch_id
        );

        foreach ($graph['nodes'] as $node) {
            if (($node['type'] ?? '') !== 'role') continue;
            $data = $node['data'] ?? [];
            $code = strtolower(trim((string)($data['role_code'] ?? $data['code'] ?? '')));
            if ($code === '') throw ValidationException::withMessages(['graph'=>'Role nodes require a stable role_code.']);
            $existing = DB::table('company_roles')->where('company_id',$companyId)->where('role_code',$code)->first();
            $permissions = array_values(array_unique(array_filter($data['permissions'] ?? [], 'is_string')));
            foreach ($permissions as $permission) {
                if (!\App\Support\CompanyPermissionMap::isKnownPermission($permission)) {
                    throw ValidationException::withMessages(['graph'=>"Role {$code} contains an unknown permission: {$permission}."]);
                }
            }
            if (!$existing && !array_key_exists('permissions',$data)) {
                throw ValidationException::withMessages(['graph'=>"New role {$code} must explicitly declare its permissions."]);
            }
            if ($existing && !array_key_exists('permissions',$data)) {
                $permissions = is_array($existing->permissions) ? $existing->permissions : (json_decode((string)$existing->permissions,true) ?: []);
            }
            if ($existing && (bool)$existing->is_system) {
                $stored = is_array($existing->permissions) ? $existing->permissions : (json_decode((string)$existing->permissions,true) ?: []);
                if (array_key_exists('permissions',$data) && array_values(array_unique($permissions)) !== array_values(array_unique($stored))) {
                    throw ValidationException::withMessages(['graph'=>"Built-in role {$code} is protected and cannot be rewritten by the organization graph."]);
                }
            } else {
                DB::table('company_roles')->updateOrInsert(
                    ['company_id'=>$companyId,'role_code'=>$code],
                    ['name'=>trim((string)($data['name'] ?? $node['label'] ?? $code)),
                     'description'=>$data['description'] ?? $existing->description ?? null,
                     'permissions'=>json_encode($permissions,JSON_THROW_ON_ERROR),
                     'is_system'=>false,'is_active'=>true,'updated_by'=>$actorUserId,
                     'updated_at'=>now(),'created_at'=>$existing->created_at ?? now()]
                );
            }
            if (!\App\Support\CompanyRoleService::canDelegateRoleForRoles($companyId,$actorRoleCodes,$code)) {
                throw ValidationException::withMessages(['graph'=>"Role {$code} exceeds the publishing user's delegation authority."]);
            }
            $manifest['updated'][]=['type'=>'role','role_code'=>$code];
        }

        $primaryAssignments = [];
        foreach ($graph['edges'] as $edge) {
            if (($edge['type'] ?? '') !== 'ASSIGNED_TO') continue;
            $source = $nodeIds[$edge['source']] ?? null;
            $target = $nodeIds[$edge['target']] ?? null;
            if (!$source || !$target || ($source['type'] ?? '') !== 'employee') continue;
            $employeeId = (int)($source['entity_id'] ?? 0);
            $employee = DB::table('employees')->where('company_id',$companyId)->where('id',$employeeId)->first();
            if (!$employee) throw ValidationException::withMessages(['graph'=>'Employee assignment must reference an employee in the active company.']);

            if (in_array(($target['type'] ?? ''),['department','sub_department'],true)) {
                $departmentCode = strtoupper((string)($target['data']['code'] ?? $target['code'] ?? ''));
                $departmentId = DB::table('company_departments')->where('company_id',$companyId)->where('code',$departmentCode)->value('id');
                if (!$departmentId) throw ValidationException::withMessages(['graph'=>"Department {$departmentCode} is not provisioned in the active company."]);
                $branchId = $edge['data']['branch_id'] ?? $source['data']['branch_id'] ?? $employee->branch_id;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>'Employee department assignment references a branch outside the active company.']);
                }
                $isPrimary = (bool)($edge['data']['is_primary'] ?? false);
                if ($isPrimary) {
                    $primaryAssignments[$employeeId] = ($primaryAssignments[$employeeId] ?? 0) + 1;
                    if ($primaryAssignments[$employeeId] > 1) throw ValidationException::withMessages(['graph'=>'An employee can have only one primary department assignment.']);
                    DB::table('employee_org_assignments')->where('company_id',$companyId)->where('employee_id',$employeeId)->whereNull('effective_until')->update(['is_primary'=>false,'updated_at'=>now()]);
                }
                DB::table('employee_org_assignments')->updateOrInsert(
                    ['company_id'=>$companyId,'employee_id'=>$employeeId,'department_id'=>$departmentId],
                    ['branch_id'=>$branchId,'role_code'=>$edge['data']['role_code'] ?? null,
                     'position_title'=>$edge['data']['position_title'] ?? null,'is_primary'=>$isPrimary,
                     'effective_until'=>null,'org_graph_managed'=>true,
                     'assigned_by'=>$actorUserId,'updated_at'=>now(),'created_at'=>now()]
                );
                $manifest['updated'][]=['type'=>'employee_org_assignment','employee_id'=>$employeeId,'department_id'=>(int)$departmentId,'primary'=>$isPrimary];
            } elseif (($target['type'] ?? '') === 'role') {
                $roleCode = strtolower((string)($target['data']['role_code'] ?? $target['data']['code'] ?? ''));
                if (!$employee->user_id) throw ValidationException::withMessages(['graph'=>'Role assignment requires an employee linked to a user account.']);
                if (!\App\Support\CompanyRoleService::canDelegateRoleForRoles($companyId,$actorRoleCodes,$roleCode)) {
                    throw ValidationException::withMessages(['graph'=>"The publishing user cannot delegate role {$roleCode}."]);
                }
                $existingMembership = DB::table('company_user')->where('company_id',$companyId)->where('user_id',$employee->user_id)->first();
                $branchId = $edge['data']['branch_id'] ?? $employee->branch_id ?? $existingMembership?->branch_id;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    throw ValidationException::withMessages(['graph'=>'Membership branch scope is outside the active company.']);
                }
                if ($branchId === null && !in_array($actorRole,['owner','admin'],true)) {
                    throw ValidationException::withMessages(['graph'=>'Only a company owner or administrator may assign an unscoped, company-wide membership.']);
                }
                if ($existingMembership && !in_array($actorRole,['owner','admin'],true)
                    && (($existingMembership->branch_id === null && $branchId !== null)
                        || ($existingMembership->branch_id !== null && (int)$existingMembership->branch_id !== (int)$branchId))) {
                    throw ValidationException::withMessages(['graph'=>'Changing or widening an existing membership branch scope requires owner or admin authority.']);
                }
                $edgeData = is_array($edge['data'] ?? null) ? $edge['data'] : [];
                $makePrimary = array_key_exists('is_primary', $edgeData)
                    ? (bool) $edgeData['is_primary']
                    : in_array((string) ($existingMembership?->role_code ?? ''), ['viewer', 'employee'], true);
                app(\App\Services\CompanyUserRoleService::class)->assign(
                    $companyId,
                    (int) $employee->user_id,
                    $roleCode,
                    $branchId === null ? null : (int) $branchId,
                    $actorUserId,
                    $makePrimary
                );
                $manifest['updated'][]=['type'=>'company_membership_role','employee_id'=>$employeeId,'user_id'=>(int)$employee->user_id,'role_code'=>$roleCode,'branch_id'=>$branchId,'is_primary'=>$makePrimary];
            } elseif (($target['type'] ?? '') === 'user') {
                $targetUserId = (int)($target['entity_id'] ?? $target['data']['user_id'] ?? 0);
                if (!$employee->user_id || (int)$employee->user_id !== $targetUserId) {
                    throw ValidationException::withMessages(['graph'=>'Employee-to-user assignment must match the existing employee.user_id link.']);
                }
            }
        }

        // Explicit removals end graph-managed assignments while preserving
        // the source rows and historical effective dates.
        foreach ($graph['nodes'] as $employeeNode) {
            if (($employeeNode['type'] ?? '') !== 'employee' || empty($employeeNode['entity_id'])) continue;
            $employeeId = (int) $employeeNode['entity_id'];
            $employee = DB::table('employees')->where('company_id', $companyId)->where('id', $employeeId)->first();
            if (!$employee) continue;
            $employeeData = is_array($employeeNode['data'] ?? null) ? $employeeNode['data'] : [];

            if ($employee->user_id && Schema::hasTable('company_user_roles')) {
                $roleRemovals = array_values(array_unique(array_map('strval', $employeeData['role_removals'] ?? [])));
                foreach ($roleRemovals as $roleCode) {
                    DB::table('company_user_roles')
                        ->where('company_id', $companyId)
                        ->where('user_id', $employee->user_id)
                        ->where('role_code', $roleCode)
                        ->where('org_graph_managed', true)
                        ->where('is_active', true)
                        ->update(['is_active' => false, 'is_primary' => false, 'updated_at' => now()]);
                }

                $membership = DB::table('company_user')
                    ->where('company_id', $companyId)
                    ->where('user_id', $employee->user_id)
                    ->where('is_active', true)
                    ->first();
                if ($membership && in_array((string) $membership->role_code, $roleRemovals, true)) {
                    $replacement = DB::table('company_user_roles')
                        ->where('company_id', $companyId)
                        ->where('user_id', $employee->user_id)
                        ->where('is_active', true)
                        ->where('is_primary', true)
                        ->orderBy('id')
                        ->first();
                    if (!$replacement) {
                        throw ValidationException::withMessages(['graph' => 'Removing a primary company role requires a replacement primary role.']);
                    }
                    DB::table('company_user')->where('company_id', $companyId)->where('user_id', $employee->user_id)->update([
                        'role_code' => $replacement->role_code,
                        'branch_id' => $replacement->branch_id,
                        'updated_at' => now(),
                    ]);
                }

                foreach ($roleRemovals as $roleCode) {
                    $manifest['updated'][] = ['type' => 'company_membership_role_removed', 'employee_id' => $employeeId, 'user_id' => (int) $employee->user_id, 'role_code' => $roleCode];
                }
            }

            $departmentRemovals = array_values(array_unique(array_map('strval', $employeeData['department_removals'] ?? [])));
            foreach ($departmentRemovals as $codeOrId) {
                $departmentId = ctype_digit($codeOrId)
                    ? (int) $codeOrId
                    : (int) DB::table('company_departments')->where('company_id', $companyId)->where('code', strtoupper($codeOrId))->value('id');
                if ($departmentId <= 0) continue;
                DB::table('employee_org_assignments')
                    ->where('company_id', $companyId)
                    ->where('employee_id', $employeeId)
                    ->where('department_id', $departmentId)
                    ->where('org_graph_managed', true)
                    ->whereNull('effective_until')
                    ->update([
                        'effective_until' => now()->toDateString(),
                        'is_primary' => false,
                        'updated_at' => now(),
                    ]);
                $manifest['updated'][] = ['type' => 'employee_department_assignment_ended', 'employee_id' => $employeeId, 'department_id' => $departmentId];
            }
        }

        foreach ($graph['nodes'] as $node) {
            if (($node['type'] ?? '') !== 'user') continue;
            $userId = (int)($node['entity_id'] ?? $node['data']['user_id'] ?? 0);
            $membership = DB::table('company_user')->where('company_id',$companyId)->where('user_id',$userId)->where('is_active',true)->first();
            if (!$membership) {
                if (!empty($node['data']['permissions'])) throw ValidationException::withMessages(['graph'=>'User overrides require an active membership in the active company.']);
                continue;
            }
            if (!\App\Support\CompanyRoleService::canDelegateRoleForRoles($companyId,$actorRoleCodes,(string)$membership->role_code)) {
                throw ValidationException::withMessages(['graph'=>'The publishing user cannot administer overrides for this membership role.']);
            }
            $userData = is_array($node['data'] ?? null) ? $node['data'] : [];
            $permissionsAreExplicit = array_key_exists('permissions', $userData);
            $requestedPermissions = array_values(array_unique($userData['permissions'] ?? []));
            // Graph-owned grants are an explicit allow-list only when the
            // graph actually carries that field. Missing legacy fields do not
            // revoke user grants. When an explicit list drops a prior allow,
            // retain the audit row but convert the stale allow to deny.
            if ($permissionsAreExplicit) {
                $managedAllows = DB::table('company_user_permissions')
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->where('org_graph_managed', true)
                    ->where('effect', 'allow')
                    ->pluck('permission_code')
                    ->map(static fn ($permission): string => (string) $permission)
                    ->all();
                $stalePermissions = array_values(array_diff($managedAllows, $requestedPermissions));
                foreach ($stalePermissions as $stalePermission) {
                    DB::table('company_user_permissions')
                        ->where('company_id', $companyId)
                        ->where('user_id', $userId)
                        ->where('permission_code', $stalePermission)
                        ->where('org_graph_managed', true)
                        ->update([
                            'effect' => 'deny',
                            'granted_by' => $actorUserId,
                            'updated_at' => now(),
                        ]);
                    $manifest['updated'][] = [
                        'type' => 'user_permission_pruned',
                        'user_id' => $userId,
                        'permission_code' => $stalePermission,
                    ];
                }
            }

            foreach ($requestedPermissions as $permission) {
                if (!is_string($permission) || !\App\Support\CompanyPermissionMap::isUserGrantable($permission)) {
                    throw ValidationException::withMessages(['graph'=>'Per-user overrides may only grant known, non-protected permissions.']);
                }
                DB::table('company_user_permissions')->updateOrInsert(
                    ['company_id'=>$companyId,'user_id'=>$userId,'permission_code'=>$permission],
                    ['effect'=>'allow','org_graph_managed'=>true,'granted_by'=>$actorUserId,'updated_at'=>now(),'created_at'=>now()]
                );
            }
            foreach (array_values(array_unique($node['data']['permission_removals'] ?? [])) as $permission) {
                if (!is_string($permission) || !\App\Support\CompanyPermissionMap::isUserGrantable($permission)) {
                    throw ValidationException::withMessages(['graph'=>'Only known, non-protected user grants can be removed.']);
                }
                DB::table('company_user_permissions')->updateOrInsert(
                    ['company_id'=>$companyId,'user_id'=>$userId,'permission_code'=>$permission],
                    ['effect'=>'deny','org_graph_managed'=>true,'granted_by'=>$actorUserId,'updated_at'=>now(),'created_at'=>now()]
                );
            }
        }
    }

    private function starterGraph(int $companyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->first();
        $rootId = 'company-' . $companyId;
        $nodes = [[
            'id' => $rootId,
            'type' => 'company',
            'label' => $company?->name ?? 'Company',
            'position' => ['x' => 520, 'y' => 55],
            'data' => [],
        ]];

        $sites = DB::table('branches')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('site_type')
            ->orderBy('name')
            ->get();
        $hasHeadquarters = false;
        foreach ($sites as $index => $site) {
            $type = match ((string) ($site->site_type ?? 'branch')) {
                'headquarters' => 'headquarters',
                'retail_store' => 'retail_store',
                default => strtoupper((string) $site->code) === 'HQ' ? 'headquarters' : 'branch',
            };
            if ($type === 'headquarters') $hasHeadquarters = true;
            $nodes[] = [
                'id' => 'site-' . $site->id,
                'type' => $type,
                'entity_id' => (int) $site->id,
                'label' => (string) $site->name,
                'position' => ['x' => 150 + (($index % 4) * 280), 'y' => 230 + (intdiv($index, 4) * 170)],
                'data' => ['code' => (string) $site->code, 'name' => (string) $site->name],
            ];
        }

        if (!$hasHeadquarters) {
            $usedCodes = $sites->pluck('code')->map(static fn ($code): string => strtoupper((string) $code))->all();
            $nodes[] = [
                'id' => 'headquarters-' . $companyId,
                'type' => 'headquarters',
                'label' => 'Headquarters',
                'position' => ['x' => 520, 'y' => 230],
                'data' => ['code' => in_array('HQ', $usedCodes, true) ? 'HEADQUARTERS' : 'HQ', 'name' => 'Headquarters'],
            ];
        }

        $edges = [];
        foreach ($nodes as $node) {
            if (in_array($node['type'], ['headquarters', 'branch', 'retail_store'], true)) {
                $edges[] = [
                    'id' => 'edge-' . $node['id'],
                    'source' => $rootId,
                    'target' => $node['id'],
                    'type' => 'CONTAINS',
                ];
            }
        }

        return ['schema_version' => 1, 'nodes' => $nodes, 'edges' => $edges];
    }
}
