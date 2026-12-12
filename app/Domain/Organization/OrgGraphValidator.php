<?php

namespace App\Domain\Organization;

use Illuminate\Support\Facades\DB;

final class OrgGraphValidator
{
    private const NODE_TYPES = ['company','headquarters','branch','retail_store','warehouse','department','sub_department','cost_center','role','employee','user'];
    private const EDGE_TYPES = ['CONTAINS','REPORTS_TO','ESCALATES_TO','APPROVAL_ROUTE','TRANSFER_ROUTE','ASSIGNED_TO'];

    public function validate(int $companyId, array $graph): array
    {
        $errors = [];
        $warnings = [];
        $nodes = $graph['nodes'] ?? null;
        $edges = $graph['edges'] ?? null;
        if (!is_array($nodes) || !is_array($edges)) {
            return ['valid'=>false,'errors'=>[['code'=>'GRAPH_SHAPE','message'=>'Graph must contain nodes and edges arrays.']],'warnings'=>[]];
        }

        $byId = [];
        foreach ($nodes as $index => $node) {
            if (!is_array($node) || !is_string($node['id'] ?? null) || !is_string($node['type'] ?? null)) {
                $errors[] = ['code'=>'NODE_SHAPE','path'=>"nodes.$index",'message'=>'Every node needs a string id and type.'];
                continue;
            }
            if (isset($byId[$node['id']])) $errors[] = ['code'=>'DUPLICATE_NODE','node'=>$node['id'],'message'=>'Node identifiers must be unique.'];
            if (!in_array($node['type'], self::NODE_TYPES, true)) $errors[] = ['code'=>'NODE_TYPE','node'=>$node['id'],'message'=>'Unsupported node type.'];
            $byId[$node['id']] = $node;
            $data = $node['data'] ?? [];
            if (in_array($node['type'], ['warehouse','department','sub_department','cost_center'], true)) {
                $branchId = $data['branch_id'] ?? $node['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    $errors[] = ['code'=>'CROSS_COMPANY_BRANCH','node'=>$node['id'],'message'=>'Node branch scope must belong to the active company.'];
                }
            }
            if ($node['type'] === 'user') {
                $userId = (int)($node['entity_id'] ?? $data['user_id'] ?? 0);
                if ($userId > 0 && !DB::table('company_user')->where('company_id',$companyId)->where('user_id',$userId)->where('is_active',true)->exists()
                    && !DB::table('employees')->where('company_id',$companyId)->where('user_id',$userId)->exists()) {
                    $errors[] = ['code'=>'CROSS_COMPANY_USER','node'=>$node['id'],'message'=>'User node must reference an active company member or an employee linked to this company.'];
                }
            }
            if (isset($node['entity_id']) && $node['entity_id'] !== null) {
                $table = match ($node['type']) {
                    'branch','retail_store' => 'branches',
                    'warehouse' => 'warehouses',
                    'employee' => 'employees',
                    'role' => 'company_roles',
                    'department','sub_department' => 'company_departments',
                    'cost_center' => 'company_cost_centers',
                    default => null,
                };
                if ($table && !$this->entityBelongsToCompany($table, (int)$node['entity_id'], $companyId)) {
                    $errors[] = ['code'=>'CROSS_COMPANY_ENTITY','node'=>$node['id'],'message'=>'Referenced record does not belong to the active company.'];
                }
            }
        }

        $reports = [];
        $contains = [];
        foreach ($edges as $index => $edge) {
            if (!is_array($edge) || !isset($edge['source'],$edge['target'],$edge['type'])) {
                $errors[] = ['code'=>'EDGE_SHAPE','path'=>"edges.$index",'message'=>'Every edge needs source, target and type.'];
                continue;
            }
            if (!isset($byId[$edge['source']], $byId[$edge['target']])) {
                $errors[] = ['code'=>'DANGLING_EDGE','path'=>"edges.$index",'message'=>'Edge references a node that does not exist.'];
                continue;
            }
            if (!in_array($edge['type'], self::EDGE_TYPES, true)) {
                $errors[] = ['code'=>'EDGE_TYPE','path'=>"edges.$index",'message'=>'Unsupported edge type.'];
                continue;
            }
            if ($edge['source'] === $edge['target']) $errors[] = ['code'=>'SELF_EDGE','path'=>"edges.$index",'message'=>'A node cannot connect to itself.'];
            if ($edge['type'] === 'ASSIGNED_TO') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (($source['type'] ?? '') !== 'employee' || !in_array(($target['type'] ?? ''), ['department','sub_department','role','user'], true)) {
                    $errors[] = ['code'=>'ASSIGNMENT_EDGE','path'=>"edges.$index",'message'=>'ASSIGNED_TO must connect an employee to a department, role or linked user.'];
                }
                $branchId = $edge['data']['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    $errors[] = ['code'=>'CROSS_COMPANY_ASSIGNMENT_BRANCH','path'=>"edges.$index",'message'=>'Assignment branch scope must belong to the active company.'];
                }
            }
            if (in_array($edge['type'], ['REPORTS_TO','ESCALATES_TO'], true)) $reports[$edge['source']][] = $edge['target'];
            if ($edge['type'] === 'CONTAINS') $contains[$edge['source']][] = $edge['target'];
        }

        foreach (['REPORTS_TO'=>$reports,'CONTAINS'=>$contains] as $type=>$adjacency) {
            if ($this->hasCycle($adjacency)) $errors[] = ['code'=>'RELATIONSHIP_CYCLE','relationship'=>$type,'message'=>"The $type relationship contains a cycle."];
        }

        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'employee' && empty($node['entity_id'])) {
                $warnings[] = ['code'=>'UNLINKED_EMPLOYEE','node'=>$node['id'],'message'=>'Employee node must be linked to an existing HR employee before publishing.'];
            }
            if (in_array(($node['type'] ?? ''), ['department','sub_department'], true) && empty($node['data']['code'] ?? $node['code'] ?? null)) {
                $errors[] = ['code'=>'DEPARTMENT_CODE','node'=>$node['id'] ?? null,'message'=>'Department nodes require a stable code.'];
            }
            if (($node['type'] ?? '') === 'cost_center' && empty($node['data']['code'] ?? $node['code'] ?? null)) {
                $errors[] = ['code'=>'COST_CENTER_CODE','node'=>$node['id'] ?? null,'message'=>'Cost centre nodes require a stable code.'];
            }
        }

        return ['valid'=>$errors === [],'errors'=>$errors,'warnings'=>$warnings];
    }

    private function entityBelongsToCompany(string $table, int $id, int $companyId): bool
    {
        if (!in_array($table, ['branches','warehouses','employees','company_roles','company_departments','company_cost_centers'], true)) return false;
        return DB::table($table)->where('id',$id)->where('company_id',$companyId)->exists();
    }

    private function hasCycle(array $adjacency): bool
    {
        $visiting = []; $visited = [];
        $walk = function(string $id) use (&$walk,&$visiting,&$visited,$adjacency): bool {
            if (isset($visiting[$id])) return true;
            if (isset($visited[$id])) return false;
            $visiting[$id] = true;
            foreach ($adjacency[$id] ?? [] as $next) if ($walk((string)$next)) return true;
            unset($visiting[$id]); $visited[$id] = true;
            return false;
        };
        foreach (array_keys($adjacency) as $id) if ($walk((string)$id)) return true;
        return false;
    }
}
