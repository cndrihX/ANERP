<?php

namespace App\Domain\Organization;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OrgGraphValidator
{
    private const NODE_TYPES = ['company','headquarters','branch','retail_store','warehouse','department','sub_department','cost_center','role','employee','user'];
    private const EDGE_TYPES = ['CONTAINS','REPORTS_TO','ESCALATES_TO','APPROVAL_ROUTE','TRANSFER_ROUTE','ASSIGNED_TO'];
    private const ROUTE_NODE_TYPES = ['role','department','sub_department','employee','user'];

    public function validate(int $companyId, array $graph): array
    {
        $errors = [];
        $warnings = [];
        $nodes = $graph['nodes'] ?? null;
        $edges = $graph['edges'] ?? null;
        if (!is_array($nodes) || !is_array($edges)) {
            return ['valid'=>false,'errors'=>[['code'=>'GRAPH_SHAPE','message'=>'Graph must contain nodes and edges arrays.']],'warnings'=>[]];
        }

        $companyRoots = array_values(array_filter(
            $nodes,
            static fn ($node): bool => is_array($node) && ($node['type'] ?? '') === 'company'
        ));
        if (count($companyRoots) !== 1) {
            $errors[] = ['code'=>'COMPANY_ROOT_COUNT','message'=>'The organization graph must contain exactly one Company root node.'];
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
            if (!is_array($data)) {
                $errors[] = ['code'=>'NODE_DATA','path'=>"nodes.$index.data",'message'=>'Node data must be an object/map.'];
                $data = [];
            }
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
                    'branch','headquarters','retail_store' => 'branches',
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

            $this->validateFinanceAndLimitFields($companyId, "nodes.$index", $node['id'], $data, $errors);
        }

        $reports = [];
        $escalations = [];
        $contains = [];
        $approvalRoutes = [];
        $approvalStageOrders = [];
        $primaryRoleAssignments = [];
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
            $edgeData = $edge['data'] ?? [];
            if (!is_array($edgeData)) {
                $errors[] = ['code'=>'EDGE_DATA','path'=>"edges.$index.data",'message'=>'Edge data must be an object/map.'];
                $edgeData = [];
            }
            if ($edge['source'] === $edge['target']) $errors[] = ['code'=>'SELF_EDGE','path'=>"edges.$index",'message'=>'A node cannot connect to itself.'];
            if ($edge['type'] === 'ASSIGNED_TO') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (($source['type'] ?? '') !== 'employee' || !in_array(($target['type'] ?? ''), ['department','sub_department','role','user'], true)) {
                    $errors[] = ['code'=>'ASSIGNMENT_EDGE','path'=>"edges.$index",'message'=>'ASSIGNED_TO must connect an employee to a department, role or linked user.'];
                }
                $branchId = $edgeData['branch_id'] ?? null;
                if ($branchId !== null && !DB::table('branches')->where('company_id',$companyId)->where('id',$branchId)->exists()) {
                    $errors[] = ['code'=>'CROSS_COMPANY_ASSIGNMENT_BRANCH','path'=>"edges.$index",'message'=>'Assignment branch scope must belong to the active company.'];
                }
            }
            if ($edge['type'] === 'ASSIGNED_TO') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (($source['type'] ?? '') === 'employee' && ($target['type'] ?? '') === 'role') {
                    $roleData = is_array($target['data'] ?? null) ? $target['data'] : [];
                    $roleCode = strtolower(trim((string) ($roleData['role_code'] ?? $roleData['code'] ?? '')));
                    if (in_array($roleCode, ['owner', 'admin'], true)) {
                        $errors[] = ['code'=>'PROTECTED_PRIMARY_ROLE','path'=>"edges.$index",'message'=>'Owner and Administrator cannot be assigned as secondary employee roles.'];
                    }
                    if ((bool) ($edgeData['is_primary'] ?? false)) {
                        $primaryRoleAssignments[$edge['source']][] = $index;
                    }
                }
            }
            if ($edge['type'] === 'REPORTS_TO') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (($source['type'] ?? '') !== 'employee' || ($target['type'] ?? '') !== 'employee'
                    || empty($source['entity_id']) || empty($target['entity_id'])) {
                    $errors[] = ['code'=>'REPORTS_TO_ENDPOINT','path'=>"edges.$index",'message'=>'REPORTS_TO must connect two linked employee records.'];
                }
                $reports[$edge['source']][] = $edge['target'];
            }
            if ($edge['type'] === 'ESCALATES_TO') {
                $allowed = ['role','department','sub_department','employee','user'];
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (!in_array(($source['type'] ?? ''), $allowed, true) || !in_array(($target['type'] ?? ''), $allowed, true)) {
                    $errors[] = ['code'=>'ESCALATION_ENDPOINT','path'=>"edges.$index",'message'=>'ESCALATES_TO must connect a role, department, employee or user node.'];
                }
                if (isset($edgeData['after_minutes']) && (!is_numeric($edgeData['after_minutes']) || (int) $edgeData['after_minutes'] < 0)) {
                    $errors[] = ['code'=>'ESCALATION_DELAY','path'=>"edges.$index",'message'=>'Escalation delay must be a non-negative number of minutes.'];
                }
                $escalations[$edge['source']][] = $edge['target'];
            }
            if ($edge['type'] === 'TRANSFER_ROUTE') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (($source['type'] ?? '') !== 'warehouse' || ($target['type'] ?? '') !== 'warehouse') {
                    $errors[] = ['code'=>'TRANSFER_ROUTE_ENDPOINT','path'=>"edges.$index",'message'=>'TRANSFER_ROUTE must connect source and destination warehouse nodes. Select warehouses explicitly when using the branch-to-branch shortcut.'];
                }
                if (($source['entity_id'] ?? null) !== null && ($target['entity_id'] ?? null) !== null
                    && (int) $source['entity_id'] === (int) $target['entity_id']) {
                    $errors[] = ['code'=>'TRANSFER_ROUTE_SELF','path'=>"edges.$index",'message'=>'A warehouse cannot transfer stock to itself.'];
                }
                if (isset($edgeData['estimated_days']) && (!is_numeric($edgeData['estimated_days']) || (int) $edgeData['estimated_days'] < 0)) {
                    $errors[] = ['code'=>'TRANSFER_ROUTE_DAYS','path'=>"edges.$index",'message'=>'Estimated transfer days must be a non-negative number.'];
                }
            }
            if ($edge['type'] === 'APPROVAL_ROUTE') {
                $source = $byId[$edge['source']];
                $target = $byId[$edge['target']];
                if (!in_array(($source['type'] ?? ''), self::ROUTE_NODE_TYPES, true) || ($target['type'] ?? '') !== 'role') {
                    $errors[] = ['code'=>'APPROVAL_ROUTE_ENDPOINT','path'=>"edges.$index",'message'=>'APPROVAL_ROUTE must connect a workflow subject to an approver role node.'];
                }
                $approvalRoutes[$edge['source']][] = $edge['target'];
                $routeData = is_array($edge['data'] ?? null) ? $edge['data'] : [];
                $moduleKey = strtolower(trim((string) ($routeData['module_key'] ?? '')));
                $submoduleKey = strtolower(trim((string) ($routeData['submodule_key'] ?? '')));
                $actionKey = strtolower(trim((string) ($routeData['action_key'] ?? '')));
                $hasStageOrder = array_key_exists('stage_order', $routeData) || array_key_exists('stage', $routeData);
                $stageOrder = (int) ($routeData['stage_order'] ?? $routeData['stage'] ?? 0);
                $hasAmountLimit = array_key_exists('amount_limit', $routeData) || array_key_exists('max_amount', $routeData);
                if (!$hasStageOrder && $hasAmountLimit) {
                    // Legacy amount-limit-only approval edges remain supported.
                    if ($moduleKey === '' || $submoduleKey === '' || $actionKey === '') {
                        $errors[] = ['code'=>'APPROVAL_LIMIT_FIELDS','path'=>"edges.$index",'message'=>'Amount-limit routes require module_key, submodule_key and action_key.'];
                    }
                } elseif ($moduleKey === '' || $submoduleKey === '' || !in_array($actionKey, ['create','update','delete'], true) || $stageOrder < 1) {
                    $errors[] = ['code'=>'APPROVAL_STAGE_FIELDS','path'=>"edges.$index",'message'=>'Ordered APPROVAL_ROUTE requires module_key, submodule_key, create/update/delete action and positive stage_order.'];
                } else {
                    $stageKey = $moduleKey . '|' . $submoduleKey . '|' . $actionKey;
                    if (isset($approvalStageOrders[$stageKey][$stageOrder])) {
                        $errors[] = ['code'=>'DUPLICATE_APPROVAL_STAGE','path'=>"edges.$index",'message'=>'Approval stage_order must be unique within each module/submodule/action.'];
                    }
                    $approvalStageOrders[$stageKey][$stageOrder] = true;
                }
            }
            if ($edge['type'] === 'CONTAINS') $contains[$edge['source']][] = $edge['target'];

            $this->validateFinanceAndLimitFields($companyId, "edges.$index", (string) ($edge['id'] ?? "edges.$index"), $edgeData, $errors);
        }

        foreach ($reports as $employeeNodeId => $managers) {
            if (count(array_unique($managers)) > 1) {
                $errors[] = ['code'=>'MULTIPLE_REPORTING_MANAGERS','node'=>$employeeNodeId,'message'=>'An employee may have only one active direct reporting manager. Use ESCALATES_TO for additional escalation routes.'];
            }
        }

        foreach (['REPORTS_TO'=>$reports,'ESCALATES_TO'=>$escalations,'CONTAINS'=>$contains,'APPROVAL_ROUTE'=>$approvalRoutes] as $type=>$adjacency) {
            if ($this->hasCycle($adjacency)) $errors[] = ['code'=>'RELATIONSHIP_CYCLE','relationship'=>$type,'message'=>"The $type relationship contains a cycle."];
        }

        foreach ($primaryRoleAssignments as $employeeNodeId => $indexes) {
            if (count($indexes) > 1) {
                $errors[] = ['code'=>'MULTIPLE_PRIMARY_ROLES','node'=>$employeeNodeId,'message'=>'An employee may have only one primary company role; other role assignments must remain secondary.'];
            }
        }

        $headquartersNodes = array_values(array_filter($nodes, static fn ($node): bool => is_array($node) && ($node['type'] ?? '') === 'headquarters'));
        $companyRootIds = array_map(
            static fn (array $node): string => (string) $node['id'],
            $companyRoots
        );
        if (count($headquartersNodes) !== 1) {
            $errors[] = ['code'=>'HEADQUARTERS_COUNT','message'=>'The organization graph must contain exactly one explicit Headquarters site beneath the Company root.'];
        } elseif (count($companyRootIds) === 1) {
            $headquartersId = (string) $headquartersNodes[0]['id'];
            $attached = false;
            foreach ($edges as $edge) {
                if (($edge['type'] ?? '') === 'CONTAINS'
                    && ($edge['target'] ?? null) === $headquartersId
                    && (string) ($edge['source'] ?? '') === $companyRootIds[0]) {
                    $attached = true;
                    break;
                }
            }
            if (!$attached) {
                $errors[] = ['code'=>'HEADQUARTERS_PARENT','node'=>$headquartersId,'message'=>'Headquarters must be an explicit site directly beneath the Company root.'];
            }
        }

        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'user') {
                $nodeData = is_array($node['data'] ?? null) ? $node['data'] : [];
                $userId = (int) ($node['entity_id'] ?? $nodeData['user_id'] ?? 0);
                if ($userId > 0 && Schema::hasTable('company_user_permissions')) {
                    $requestedRaw = $nodeData['permissions'] ?? [];
                    $removalsRaw = $nodeData['permission_removals'] ?? [];
                    if (!is_array($requestedRaw)) $errors[] = ['code'=>'INVALID_USER_PERMISSIONS','node'=>$node['id'],'message'=>'permissions must be an array of permission codes.'];
                    if (!is_array($removalsRaw)) $errors[] = ['code'=>'INVALID_USER_PERMISSION_REMOVALS','node'=>$node['id'],'message'=>'permission_removals must be an array of permission codes.'];
                    $requested = array_values(array_unique(is_array($requestedRaw) ? $requestedRaw : []));
                    $removals = array_values(array_unique(is_array($removalsRaw) ? $removalsRaw : []));
                    $existingAllows = DB::table('company_user_permissions')
                        ->where('company_id', $companyId)
                        ->where('user_id', $userId)
                        ->where('effect', 'allow')
                        ->pluck('permission_code')
                        ->all();
                    foreach ($existingAllows as $permission) {
                        if (!in_array($permission, $requested, true) && !in_array($permission, $removals, true)) {
                            $errors[] = ['code'=>'STALE_USER_PERMISSION_GRANT','node'=>$node['id'],'permission'=>$permission,'message'=>"User permission {$permission} must be retained explicitly or listed in permission_removals before publishing."];
                        }
                    }
                    foreach ($removals as $permission) {
                        if (!is_string($permission) || !\App\Support\CompanyPermissionMap::isUserGrantable($permission)) {
                            $errors[] = ['code'=>'INVALID_USER_PERMISSION_REMOVAL','node'=>$node['id'],'message'=>'Only known, non-protected per-user grants can be explicitly removed.'];
                        }
                    }
                }
            }
        }

        foreach ($nodes as $employeeNode) {
            if (!is_array($employeeNode) || ($employeeNode['type'] ?? '') !== 'employee' || empty($employeeNode['entity_id'])) continue;
            $employeeId = (int) $employeeNode['entity_id'];
            $employee = DB::table('employees')->where('company_id', $companyId)->where('id', $employeeId)->first();
            if (!$employee || empty($employee->user_id)) continue;

            $employeeData = is_array($employeeNode['data'] ?? null) ? $employeeNode['data'] : [];
            if (isset($employeeData['role_removals']) && !is_array($employeeData['role_removals'])) {
                $errors[] = ['code'=>'INVALID_ROLE_REMOVALS','node'=>$employeeNode['id'],'message'=>'role_removals must be an array of role codes.'];
            }
            if (isset($employeeData['department_removals']) && !is_array($employeeData['department_removals'])) {
                $errors[] = ['code'=>'INVALID_DEPARTMENT_REMOVALS','node'=>$employeeNode['id'],'message'=>'department_removals must be an array of department codes or IDs.'];
            }
            $roleRemovals = array_map(
                static fn (string $code): string => strtolower(trim($code)),
                array_map('strval', array_values(array_unique(is_array($employeeData['role_removals'] ?? null) ? $employeeData['role_removals'] : [])))
            );
            $departmentRemovals = array_map('strval', array_values(array_unique(is_array($employeeData['department_removals'] ?? null) ? $employeeData['department_removals'] : [])));
            $desiredRoles = [];
            $desiredDepartments = [];
            $primaryRoleCount = 0;
            $primaryDepartmentCount = 0;

            foreach ($edges as $edge) {
                if (($edge['type'] ?? '') !== 'ASSIGNED_TO' || (string) ($edge['source'] ?? '') !== (string) $employeeNode['id']) continue;
                $target = $byId[(string) ($edge['target'] ?? '')] ?? null;
                if (!$target) continue;
                $targetData = is_array($target['data'] ?? null) ? $target['data'] : [];
                $assignmentData = is_array($edge['data'] ?? null) ? $edge['data'] : [];
                if (($target['type'] ?? '') === 'role') {
                    $roleCode = strtolower(trim((string) ($targetData['role_code'] ?? $targetData['code'] ?? '')));
                    if ($roleCode !== '') $desiredRoles[] = $roleCode;
                    if ((bool) ($assignmentData['is_primary'] ?? false)) $primaryRoleCount++;
                } elseif (in_array(($target['type'] ?? ''), ['department', 'sub_department'], true)) {
                    $departmentCode = strtoupper(trim((string) ($targetData['code'] ?? $target['code'] ?? '')));
                    $departmentId = $target['entity_id'] ?? null;
                    if (!$departmentId && $departmentCode !== '') {
                        $departmentId = DB::table('company_departments')->where('company_id', $companyId)->where('code', $departmentCode)->value('id');
                    }
                    if ($departmentId) $desiredDepartments[] = (int) $departmentId;
                    if ((bool) ($assignmentData['is_primary'] ?? false)) $primaryDepartmentCount++;
                }
            }
            if (count($desiredRoles) !== count(array_unique($desiredRoles))) {
                $errors[] = ['code'=>'DUPLICATE_ROLE_ASSIGNMENT','node'=>$employeeNode['id'],'message'=>'A user can have only one assignment for each role code in the same company.'];
            }
            if (count($desiredDepartments) !== count(array_unique($desiredDepartments))) {
                $errors[] = ['code'=>'DUPLICATE_DEPARTMENT_ASSIGNMENT','node'=>$employeeNode['id'],'message'=>'An employee can have only one assignment per department.'];
            }
            if ($primaryRoleCount > 1) {
                $errors[] = ['code'=>'MULTIPLE_PRIMARY_ROLES','node'=>$employeeNode['id'],'message'=>'An employee may have only one primary company role.'];
            }
            if ($primaryDepartmentCount > 1) {
                $errors[] = ['code'=>'MULTIPLE_PRIMARY_DEPARTMENTS','node'=>$employeeNode['id'],'message'=>'An employee may have only one primary department assignment.'];
            }
            foreach ($roleRemovals as $removedRoleCode) {
                if (in_array($removedRoleCode, $desiredRoles, true)) {
                    $errors[] = ['code'=>'CONFLICTING_ROLE_REMOVAL','node'=>$employeeNode['id'],'role_code'=>$removedRoleCode,'message'=>'A role cannot be assigned and removed in the same graph publication.'];
                }
            }
            $desiredDepartmentCodes = [];
            foreach ($edges as $assignmentEdge) {
                if (($assignmentEdge['type'] ?? '') !== 'ASSIGNED_TO' || (string) ($assignmentEdge['source'] ?? '') !== (string) $employeeNode['id']) continue;
                $assignmentTarget = $byId[(string) ($assignmentEdge['target'] ?? '')] ?? null;
                if (!in_array(($assignmentTarget['type'] ?? ''), ['department','sub_department'], true)) continue;
                $assignmentData = is_array($assignmentTarget['data'] ?? null) ? $assignmentTarget['data'] : [];
                $desiredDepartmentCodes[] = strtoupper(trim((string) ($assignmentData['code'] ?? $assignmentTarget['code'] ?? '')));
            }
            foreach ($departmentRemovals as $removedDepartment) {
                if (in_array(strtoupper($removedDepartment), $desiredDepartmentCodes, true)
                    || (ctype_digit($removedDepartment) && in_array((int) $removedDepartment, $desiredDepartments, true))) {
                    $errors[] = ['code'=>'CONFLICTING_DEPARTMENT_REMOVAL','node'=>$employeeNode['id'],'department'=>$removedDepartment,'message'=>'A department cannot be assigned and removed in the same graph publication.'];
                }
            }

            if (Schema::hasTable('company_user_roles')) {
                $existingRoles = DB::table('company_user_roles')
                    ->where('company_id', $companyId)
                    ->where('user_id', $employee->user_id)
                    ->where('is_active', true)
                    ->where('org_graph_managed', true)
                    ->get(['role_code', 'is_primary']);
                foreach ($existingRoles as $existingRole) {
                    $code = (string) $existingRole->role_code;
                    if (in_array($code, $desiredRoles, true)) continue;
                    if (!in_array($code, $roleRemovals, true)) {
                        $errors[] = ['code'=>'STALE_ROLE_ASSIGNMENT','node'=>$employeeNode['id'],'role_code'=>$code,'message'=>"Role assignment {$code} must remain connected or be listed in role_removals before publishing."];
                    } elseif ((bool) $existingRole->is_primary && $primaryRoleCount !== 1) {
                        $errors[] = ['code'=>'PRIMARY_ROLE_REPLACEMENT_REQUIRED','node'=>$employeeNode['id'],'role_code'=>$code,'message'=>'Removing a primary role requires exactly one replacement primary role assignment.'];
                    }
                }
                foreach ($roleRemovals as $code) {
                    $exists = $existingRoles->contains(static fn ($row): bool => (string) $row->role_code === $code);
                    if (!$exists) $errors[] = ['code'=>'UNKNOWN_ROLE_REMOVAL','node'=>$employeeNode['id'],'role_code'=>$code,'message'=>"Role {$code} is not an active graph-managed role assignment for this employee."];
                }
            }

            if (Schema::hasTable('employee_org_assignments')) {
                $existingDepartments = DB::table('employee_org_assignments')
                    ->join('company_departments', 'company_departments.id', '=', 'employee_org_assignments.department_id')
                    ->where('employee_org_assignments.company_id', $companyId)
                    ->where('employee_org_assignments.employee_id', $employeeId)
                    ->where('employee_org_assignments.org_graph_managed', true)
                    ->whereNull('employee_org_assignments.effective_until')
                    ->get([
                        'employee_org_assignments.department_id',
                        'employee_org_assignments.is_primary',
                        'company_departments.code',
                    ]);
                foreach ($existingDepartments as $existingDepartment) {
                    $departmentId = (int) $existingDepartment->department_id;
                    if (in_array($departmentId, $desiredDepartments, true)) continue;
                    $code = (string) $existingDepartment->code;
                    if (!in_array($code, $departmentRemovals, true) && !in_array((string) $departmentId, $departmentRemovals, true)) {
                        $errors[] = ['code'=>'STALE_DEPARTMENT_ASSIGNMENT','node'=>$employeeNode['id'],'department_code'=>$code,'message'=>"Department assignment {$code} must remain connected or be listed in department_removals before publishing."];
                    } elseif ((bool) $existingDepartment->is_primary && $primaryDepartmentCount !== 1
                        && ($desiredDepartments !== [] || $existingDepartments->count() > count($departmentRemovals))) {
                        $errors[] = ['code'=>'PRIMARY_DEPARTMENT_REPLACEMENT_REQUIRED','node'=>$employeeNode['id'],'message'=>'Removing the primary department while other assignments remain requires exactly one replacement primary department.'];
                    }
                }
                foreach ($departmentRemovals as $codeOrId) {
                    $exists = $existingDepartments->contains(static fn ($row): bool =>
                        (string) $row->code === $codeOrId || (string) $row->department_id === $codeOrId
                    );
                    if (!$exists) $errors[] = ['code'=>'UNKNOWN_DEPARTMENT_REMOVAL','node'=>$employeeNode['id'],'department'=>$codeOrId,'message'=>"Department assignment {$codeOrId} is not active and graph-managed for this employee."];
                }
            }
        }

        foreach ($approvalStageOrders as $key => $stages) {
            $numbers = array_keys($stages);
            sort($numbers);
            if ($numbers !== range(1, count($numbers))) {
                $errors[] = ['code'=>'APPROVAL_STAGE_SEQUENCE','route'=>$key,'message'=>'Approval stages must be contiguous and start at 1.'];
            }
        }

        foreach ($nodes as $node) {
            if (!is_array($node)) continue;
            if (($node['type'] ?? '') === 'employee' && empty($node['entity_id'])) {
                $warnings[] = ['code'=>'UNLINKED_EMPLOYEE','node'=>$node['id'],'message'=>'Employee node must be linked to an existing HR employee before publishing.'];
            }
            $nodeData = is_array($node['data'] ?? null) ? $node['data'] : [];
            if (in_array(($node['type'] ?? ''), ['department','sub_department'], true) && empty($nodeData['code'] ?? $node['code'] ?? null)) {
                $errors[] = ['code'=>'DEPARTMENT_CODE','node'=>$node['id'] ?? null,'message'=>'Department nodes require a stable code.'];
            }
            if (($node['type'] ?? '') === 'cost_center' && empty($nodeData['code'] ?? $node['code'] ?? null)) {
                $errors[] = ['code'=>'COST_CENTER_CODE','node'=>$node['id'] ?? null,'message'=>'Cost centre nodes require a stable code.'];
            }
        }

        return ['valid'=>$errors === [],'errors'=>$errors,'warnings'=>$warnings];
    }

    private function validateFinanceAndLimitFields(int $companyId, string $path, string $refId, array $data, array &$errors): void
    {
        foreach (['amount_limit', 'max_amount'] as $amountKey) {
            if (array_key_exists($amountKey, $data) && $data[$amountKey] !== null && $data[$amountKey] !== '') {
                if (!is_numeric($data[$amountKey]) || (float) $data[$amountKey] < 0) {
                    $errors[] = ['code'=>'INVALID_LIMIT_AMOUNT','path'=>$path,'node'=>$refId,'message'=>"{$amountKey} must be a non-negative number."];
                }
            }
        }

        foreach (['currency', 'currency_code'] as $currencyKey) {
            if (array_key_exists($currencyKey, $data) && $data[$currencyKey] !== null && $data[$currencyKey] !== '') {
                $code = strtoupper(trim((string) $data[$currencyKey]));
                if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
                    $errors[] = ['code'=>'INVALID_CURRENCY','path'=>$path,'node'=>$refId,'message'=>"{$currencyKey} must be a valid 3-letter currency code."];
                }
            }
        }

        if (isset($data['cost_center_id']) && $data['cost_center_id'] !== null && $data['cost_center_id'] !== '') {
            if (!$this->entityBelongsToCompany('company_cost_centers', (int) $data['cost_center_id'], $companyId)) {
                $errors[] = ['code'=>'CROSS_COMPANY_COST_CENTER','path'=>$path,'node'=>$refId,'message'=>'Referenced cost centre does not belong to the active company.'];
            }
        }

        if (isset($data['department_id']) && $data['department_id'] !== null && $data['department_id'] !== '') {
            if (!$this->entityBelongsToCompany('company_departments', (int) $data['department_id'], $companyId)) {
                $errors[] = ['code'=>'CROSS_COMPANY_DEPARTMENT','path'=>$path,'node'=>$refId,'message'=>'Referenced department does not belong to the active company.'];
            }
        }

        if (isset($data['employee_id']) && $data['employee_id'] !== null && $data['employee_id'] !== '') {
            if (!$this->entityBelongsToCompany('employees', (int) $data['employee_id'], $companyId)) {
                $errors[] = ['code'=>'CROSS_COMPANY_EMPLOYEE','path'=>$path,'node'=>$refId,'message'=>'Referenced employee does not belong to the active company.'];
            }
        }

        foreach (['finance_account_id', 'gl_account_id', 'account_id'] as $accountKey) {
            if (isset($data[$accountKey]) && $data[$accountKey] !== null && $data[$accountKey] !== '') {
                if (!$this->financeAccountBelongsToCompany((int) $data[$accountKey], $companyId)) {
                    $errors[] = ['code'=>'CROSS_COMPANY_FINANCE_ACCOUNT','path'=>$path,'node'=>$refId,'message'=>'Referenced finance account does not belong to the active company.'];
                }
            }
        }
    }

    private function entityBelongsToCompany(string $table, int $id, int $companyId): bool
    {
        if (!in_array($table, ['branches','warehouses','employees','company_roles','company_departments','company_cost_centers'], true)) return false;
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'company_id')) return false;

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

    private function financeAccountBelongsToCompany(int $accountId, int $companyId): bool
    {
        if ($accountId <= 0) {
            return false;
        }
        foreach (['chart_of_accounts', 'gl_accounts', 'finance_accounts', 'company_accounts'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            if (!Schema::hasColumn($table, 'company_id')) {
                return false;
            }
            return DB::table($table)
                ->where('id', $accountId)
                ->where('company_id', $companyId)
                ->exists();
        }
        return false;
    }
}
