<?php

namespace App\Domain\Organization;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OrganizationWorkflowCompiler
{
    /**
     * Compile graph relationships into operational HR, warehouse and approval
     * records. Historical rows are ended/deactivated, never hard-deleted.
     *
     * @return array<string, int>
     */
    public function compile(int $companyId, int $actorUserId, array $graph): array
    {
        $nodes = [];
        foreach (($graph['nodes'] ?? []) as $node) {
            if (is_array($node) && isset($node['id'])) {
                $nodes[(string) $node['id']] = $node;
            }
        }

        $counts = ['reporting_lines' => 0, 'escalation_routes' => 0, 'transfer_routes' => 0, 'approval_policies' => 0];
        $reportingByEmployee = [];
        $representedEmployees = [];
        foreach ($nodes as $node) {
            if (($node['type'] ?? '') === 'employee' && !empty($node['entity_id'])) {
                $employeeId = $this->employeeId($companyId, $node);
                $representedEmployees[$employeeId] = true;
                $reportingByEmployee[$employeeId] = [];
            }
        }
        $escalationDesired = [];
        $transferDesired = [];
        $approvalGroups = [];

        foreach (($graph['edges'] ?? []) as $edge) {
            if (!is_array($edge)) continue;
            $type = (string) ($edge['type'] ?? '');
            $source = $nodes[(string) ($edge['source'] ?? '')] ?? null;
            $target = $nodes[(string) ($edge['target'] ?? '')] ?? null;
            if (!$source || !$target) continue;
            $data = is_array($edge['data'] ?? null) ? $edge['data'] : [];

            if ($type === 'REPORTS_TO') {
                $employeeId = $this->employeeId($companyId, $source);
                $managerId = $this->employeeId($companyId, $target);
                if ($employeeId === $managerId) {
                    throw ValidationException::withMessages(['graph' => 'An employee cannot report to themselves.']);
                }
                $reportingByEmployee[$employeeId][] = $managerId;
                DB::table('employee_reporting_lines')->updateOrInsert(
                    [
                        'company_id' => $companyId,
                        'employee_id' => $employeeId,
                        'manager_employee_id' => $managerId,
                        'relationship_type' => 'REPORTS_TO',
                    ],
                    [
                        'effective_from' => $data['effective_from'] ?? now()->toDateString(),
                        'effective_until' => null,
                        'assigned_by' => $actorUserId,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $counts['reporting_lines']++;
            }

            if ($type === 'ESCALATES_TO') {
                $from = $this->typedEndpoint($companyId, $source);
                $to = $this->typedEndpoint($companyId, $target);
                if ($from['type'] === $to['type'] && $from['id'] === $to['id']) {
                    throw ValidationException::withMessages(['graph' => 'An escalation route cannot point to itself.']);
                }
                $key = implode(':', [$from['type'], $from['id'], $to['type'], $to['id'], $data['module_key'] ?? '', $data['submodule_key'] ?? '', $data['action_key'] ?? '']);
                $escalationDesired[$key] = true;
                DB::table('company_org_escalation_routes')->updateOrInsert(
                    [
                        'company_id' => $companyId,
                        'source_type' => $from['type'],
                        'source_id' => $from['id'],
                        'target_type' => $to['type'],
                        'target_id' => $to['id'],
                        'module_key' => $data['module_key'] ?? null,
                        'submodule_key' => $data['submodule_key'] ?? null,
                        'action_key' => $data['action_key'] ?? null,
                    ],
                    [
                        'after_minutes' => isset($data['after_minutes']) ? (int) $data['after_minutes'] : null,
                        'is_active' => true,
                        'created_by' => $actorUserId,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $counts['escalation_routes']++;
            }

            if ($type === 'TRANSFER_ROUTE') {
                $sourceWarehouseId = $this->warehouseId($companyId, $source);
                $destinationWarehouseId = $this->warehouseId($companyId, $target);
                if ($sourceWarehouseId === $destinationWarehouseId) {
                    throw ValidationException::withMessages(['graph' => 'A transfer route must connect two different warehouses.']);
                }
                $transferDesired[$sourceWarehouseId . ':' . $destinationWarehouseId] = true;
                DB::table('company_branch_transfer_routes')->updateOrInsert(
                    [
                        'company_id' => $companyId,
                        'source_warehouse_id' => $sourceWarehouseId,
                        'destination_warehouse_id' => $destinationWarehouseId,
                    ],
                    [
                        'is_active' => true,
                        'estimated_days' => isset($data['estimated_days']) ? (int) $data['estimated_days'] : null,
                        'created_by' => $actorUserId,
                        'updated_at' => now(),
                        'created_at' => now(),
                    ]
                );
                $counts['transfer_routes']++;
            }

            if ($type === 'APPROVAL_ROUTE') {
                $hasStageOrder = array_key_exists('stage_order', $data) || array_key_exists('stage', $data);
                if (!$hasStageOrder) {
                    // Amount-limit-only approval edges are compiled by the
                    // existing amount-limit compiler in OrganizationArchitectureService.
                    continue;
                }
                $roleCode = $this->roleCode($target);
                $module = strtolower(trim((string) ($data['module_key'] ?? '')));
                $submodule = strtolower(trim((string) ($data['submodule_key'] ?? '')));
                $action = strtolower(trim((string) ($data['action_key'] ?? '')));
                $stage = (int) ($data['stage_order'] ?? $data['stage'] ?? 0);
                if ($module === '' || $submodule === '' || !in_array($action, ['create', 'update', 'delete'], true) || $stage < 1) {
                    throw ValidationException::withMessages(['graph' => 'Each ordered approval route requires module_key, submodule_key, action_key (create/update/delete) and a positive stage_order.']);
                }
                $key = $module . '|' . $submodule . '|' . $action;
                $approvalGroups[$key]['module'] = $module;
                $approvalGroups[$key]['submodule'] = $submodule;
                $approvalGroups[$key]['action'] = $action;
                if (isset($approvalGroups[$key]['stages'][$stage])) {
                    throw ValidationException::withMessages(['graph' => "Approval stage {$stage} is duplicated for {$module}.{$submodule}.{$action}."]);
                }
                $approvalGroups[$key]['stages'][$stage] = $roleCode;
            }
        }

        // End obsolete employee reporting lines while retaining the historical
        // reporting chain for audit and employment history. Employees present
        // in the graph with no REPORTS_TO edge have their current line ended.
        foreach (array_keys($representedEmployees) as $employeeId) {
            $desired = $reportingByEmployee[$employeeId] ?? [];
            $query = DB::table('employee_reporting_lines')
                ->where('company_id', $companyId)
                ->where('employee_id', $employeeId)
                ->where('relationship_type', 'REPORTS_TO')
                ->whereNull('effective_until');
            if ($desired !== []) $query->whereNotIn('manager_employee_id', $desired);
            $query->update(['effective_until' => now()->toDateString(), 'updated_at' => now()]);
        }

        // Graph-managed routes are reconciled by key. Removed relationships
        // are disabled rather than deleted so an audit trail remains.
        foreach (DB::table('company_org_escalation_routes')->where('company_id', $companyId)->where('is_active', true)->get() as $route) {
            $key = implode(':', [
                $route->source_type, $route->source_id, $route->target_type, $route->target_id,
                $route->module_key ?? '', $route->submodule_key ?? '', $route->action_key ?? '',
            ]);
            if (!isset($escalationDesired[$key])) {
                DB::table('company_org_escalation_routes')->where('id', $route->id)->update(['is_active' => false, 'updated_at' => now()]);
            }
        }
        foreach (DB::table('company_branch_transfer_routes')->where('company_id', $companyId)->where('is_active', true)->get() as $route) {
            $key = (int) $route->source_warehouse_id . ':' . (int) $route->destination_warehouse_id;
            if (!isset($transferDesired[$key])) {
                DB::table('company_branch_transfer_routes')->where('id', $route->id)->update(['is_active' => false, 'updated_at' => now()]);
            }
        }

        foreach ($approvalGroups as $group) {
            ksort($group['stages']);
            $stageNumbers = array_keys($group['stages']);
            if ($stageNumbers !== range(1, count($stageNumbers))) {
                throw ValidationException::withMessages(['graph' => 'Approval stage_order values must be contiguous and start at 1 for each module, submodule and action.']);
            }
            $roles = array_values($group['stages']);
            DB::table('company_approval_policies')->updateOrInsert(
                [
                    'company_id' => $companyId,
                    'module_key' => $group['module'],
                    'submodule_key' => $group['submodule'],
                    'action_key' => $group['action'],
                ],
                [
                    'approval_required' => true,
                    'approver_role_codes' => json_encode($roles, JSON_THROW_ON_ERROR),
                    'approval_stage_role_codes' => json_encode($roles, JSON_THROW_ON_ERROR),
                    'org_graph_managed' => true,
                    'direct_role_codes' => json_encode(['owner', 'admin'], JSON_THROW_ON_ERROR),
                    'updated_by' => $actorUserId,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
            $counts['approval_policies']++;
        }

        $desiredPolicyKeys = array_fill_keys(array_keys($approvalGroups), true);
        foreach (DB::table('company_approval_policies')
            ->where('company_id', $companyId)
            ->where('org_graph_managed', true)
            ->get() as $policy) {
            $key = $policy->module_key . '|' . $policy->submodule_key . '|' . $policy->action_key;
            if (!isset($desiredPolicyKeys[$key])) {
                DB::table('company_approval_policies')->where('id', $policy->id)->update([
                    'approval_stage_role_codes' => null,
                    'org_graph_managed' => false,
                    'updated_at' => now(),
                ]);
            }
        }

        return $counts;
    }

    private function employeeId(int $companyId, array $node): int
    {
        if (($node['type'] ?? '') !== 'employee' || empty($node['entity_id'])) {
            throw ValidationException::withMessages(['graph' => 'REPORTS_TO relationships must connect two linked employee records.']);
        }
        $id = (int) $node['entity_id'];
        if (!DB::table('employees')->where('company_id', $companyId)->where('id', $id)->exists()) {
            throw ValidationException::withMessages(['graph' => 'A reporting-line employee is outside the active company.']);
        }
        return $id;
    }

    private function warehouseId(int $companyId, array $node): int
    {
        if (($node['type'] ?? '') !== 'warehouse') {
            throw ValidationException::withMessages(['graph' => 'TRANSFER_ROUTE relationships must connect warehouse nodes.']);
        }
        $id = (int) ($node['entity_id'] ?? 0);
        if ($id > 0 && DB::table('warehouses')->where('company_id', $companyId)->where('id', $id)->exists()) return $id;

        $data = is_array($node['data'] ?? null) ? $node['data'] : [];
        $code = strtoupper(trim((string) ($data['code'] ?? $node['code'] ?? '')));
        $id = (int) DB::table('warehouses')->where('company_id', $companyId)->where('code', $code)->value('id');
        if ($id <= 0) throw ValidationException::withMessages(['graph' => 'A transfer route references a warehouse that has not been provisioned in this company.']);
        return $id;
    }

    private function roleCode(array $node): string
    {
        if (($node['type'] ?? '') !== 'role') {
            throw ValidationException::withMessages(['graph' => 'APPROVAL_ROUTE targets must be role nodes so the ordered policy remains deterministic.']);
        }
        $data = is_array($node['data'] ?? null) ? $node['data'] : [];
        $code = strtolower(trim((string) ($data['role_code'] ?? $data['code'] ?? '')));
        if ($code === '') throw ValidationException::withMessages(['graph' => 'APPROVAL_ROUTE target role nodes require a role_code.']);
        return $code;
    }

    /** @return array{type:string,id:int} */
    private function typedEndpoint(int $companyId, array $node): array
    {
        $type = (string) ($node['type'] ?? '');
        $data = is_array($node['data'] ?? null) ? $node['data'] : [];
        $id = (int) ($node['entity_id'] ?? 0);
        if ($type === 'role') {
            $code = strtolower(trim((string) ($data['role_code'] ?? $data['code'] ?? '')));
            $id = (int) DB::table('company_roles')->where('company_id', $companyId)->where('role_code', $code)->value('id');
        } elseif (in_array($type, ['department', 'sub_department'], true)) {
            $code = strtoupper(trim((string) ($data['code'] ?? $node['code'] ?? '')));
            $id = (int) DB::table('company_departments')->where('company_id', $companyId)->where('code', $code)->value('id');
        } elseif ($type === 'employee') {
            $id = $this->employeeId($companyId, $node);
        } elseif ($type === 'user') {
            $id = $id ?: (int) ($data['user_id'] ?? 0);
            if (!DB::table('company_user')->where('company_id', $companyId)->where('user_id', $id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['graph' => 'Escalation user must have an active membership in this company.']);
            }
        } else {
            throw ValidationException::withMessages(['graph' => 'ESCALATES_TO endpoints must be roles, departments, employees or active users.']);
        }
        if ($id <= 0) throw ValidationException::withMessages(['graph' => 'An escalation endpoint could not be resolved to an active company record.']);
        return ['type' => $type, 'id' => $id];
    }
}
