<?php

namespace App\Domain\Organization;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class OrganizationArchitecturePlanService
{
    public function preview(int $companyId, array $nextGraph): array
    {
        $currentGraph = $this->publishedGraph($companyId);
        $currentNodes = $this->index($currentGraph['nodes'] ?? []);
        $nextNodes = $this->index($nextGraph['nodes'] ?? []);
        $added = [];
        $removed = [];
        $modified = [];
        $unchanged = [];

        foreach ($nextNodes as $id => $node) {
            if (!isset($currentNodes[$id])) {
                $added[] = ['node_id' => $id, 'type' => $node['type'] ?? 'unknown', 'label' => $node['label'] ?? $id];
            } elseif ($currentNodes[$id] !== $node) {
                $modified[] = ['node_id' => $id, 'type' => $node['type'] ?? 'unknown', 'before' => $currentNodes[$id], 'after' => $node];
            } else {
                $unchanged[] = ['node_id' => $id, 'type' => $node['type'] ?? 'unknown', 'label' => $node['label'] ?? $id];
            }
        }

        foreach ($currentNodes as $id => $node) {
            if (isset($nextNodes[$id])) continue;
            $record = $this->resolveRecord($companyId, $node);
            if (!$record) continue;

            $dependencies = $this->dependencies($companyId, $record);
            $actions = $this->availableActions($record, $dependencies);
            $removed[] = [
                'node_id' => $id,
                'type' => $record['type'],
                'label' => $node['label'] ?? $record['name'],
                'record_id' => $record['id'],
                'record_code' => $record['code'],
                '_table' => $record['table'],
                'dependencies' => $dependencies,
                'available_actions' => $actions,
                'decision_required' => true,
            ];
        }

        $currentEdges = $this->indexEdges($currentGraph['edges'] ?? []);
        $nextEdges = $this->indexEdges($nextGraph['edges'] ?? []);
        $edgesAdded = array_values(array_diff_key($nextEdges, $currentEdges));
        $edgesRemoved = array_values(array_diff_key($currentEdges, $nextEdges));

        return [
            'company_id' => $companyId,
            'base_version_id' => $this->publishedVersionId($companyId),
            'nodes' => ['added' => $added, 'modified' => $modified, 'unchanged' => $unchanged, 'removed' => $removed],
            'edges' => ['added' => $edgesAdded, 'removed' => $edgesRemoved],
            'requires_explicit_removal_decisions' => $removed !== [],
            'historical_records_preserved' => true,
            '_next_nodes' => array_values($nextNodes),
            'reassignable_targets' => array_values(array_filter($nextNodes, fn (array $node): bool => $this->resolveRecord($companyId, $node) !== null)),
        ];
    }

    public function assertDecisions(int $companyId, array $plan, array $decisions): array
    {
        $required = [];
        foreach ($plan['nodes']['removed'] ?? [] as $item) $required[(string) $item['node_id']] = $item;
        $byId = [];
        foreach ($decisions as $decision) {
            if (!is_array($decision) || !isset($decision['node_id'], $decision['action'])) {
                throw ValidationException::withMessages(['removal_decisions' => 'Each removed node needs a node_id and explicit action.']);
            }
            $nodeId = (string) $decision['node_id'];
            if (isset($byId[$nodeId])) {
                throw ValidationException::withMessages(['removal_decisions' => "A decision was supplied more than once for {$nodeId}."]);
            }
            $byId[$nodeId] = $decision;
        }

        $normalized = [];
        foreach ($required as $nodeId => $item) {
            $decision = $byId[$nodeId] ?? null;
            if (!$decision) {
                throw ValidationException::withMessages(['removal_decisions' => "Choose retain, reassign or deactivate for removed node {$nodeId}."]);
            }
            $action = (string) $decision['action'];
            if (!in_array($action, $item['available_actions'], true)) {
                throw ValidationException::withMessages(['removal_decisions' => "The {$action} action is not safe or available for {$nodeId}. Its dependencies must be retained or reassigned first."]);
            }

            $targetRecord = null;
            if ($action === 'reassign') {
                $targetNodeId = (string) ($decision['target_node_id'] ?? '');
                if ($targetNodeId === '') {
                    throw ValidationException::withMessages(['removal_decisions' => "A replacement node is required to reassign {$nodeId}."]);
                }
                $targetNode = collect($plan['_next_nodes'] ?? [])->firstWhere('id', $targetNodeId);
                // The internal plan payload is optional; resolve by caller data in applyDecisions.
                // Never trust caller-supplied target records. Resolve the target
                // exclusively from the server-side preview graph and active tenant.
                $targetRecord = $this->resolveTargetFromNodeId($companyId, $targetNodeId, $targetNode);
                if (!$targetRecord || $targetRecord['table'] !== $item['_table'] || (int) $targetRecord['id'] === (int) $item['record_id']) {
                    throw ValidationException::withMessages(['removal_decisions' => "Replacement for {$nodeId} must be a different active record of the same ERP type and company."]);
                }
                $normalized[] = array_merge($decision, ['_source' => $this->resolveRecordById($companyId, $item), '_target' => $targetRecord]);
            } else {
                $normalized[] = array_merge($decision, ['_source' => $this->resolveRecordById($companyId, $item)]);
            }
        }

        foreach ($byId as $nodeId => $decision) {
            if (!isset($required[$nodeId])) {
                throw ValidationException::withMessages(['removal_decisions' => "Node {$nodeId} is not a removed provisioned entity in this plan."]);
            }
        }

        return $normalized;
    }

    public function applyDecisions(int $companyId, int $actorUserId, array $normalized): array
    {
        $applied = [];
        foreach ($normalized as $decision) {
            $source = $decision['_source'] ?? null;
            if (!$source) continue;
            $action = (string) $decision['action'];
            if ($action === 'retain') {
                $applied[] = ['node_id' => $decision['node_id'], 'action' => 'retain'];
                continue;
            }

            if ($action === 'reassign') {
                $target = $decision['_target'];
                $this->reassignStructuralReferences($companyId, $source, $target);
                $this->deactivate($source);
                $applied[] = ['node_id' => $decision['node_id'], 'action' => 'reassign', 'target_id' => $target['id']];
                continue;
            }

            $this->deactivate($source);
            $applied[] = ['node_id' => $decision['node_id'], 'action' => 'deactivate'];
        }

        return $applied;
    }

    private function publishedGraph(int $companyId): array
    {
        $architecture = DB::table('company_org_architectures')->where('company_id', $companyId)->first();
        if (!$architecture || !$architecture->published_version_id) return ['nodes' => [], 'edges' => []];
        $version = DB::table('company_org_architecture_versions')
            ->where('company_id', $companyId)
            ->where('id', $architecture->published_version_id)
            ->first();
        if (!$version) return ['nodes' => [], 'edges' => []];
        $graph = is_array($version->graph_json) ? $version->graph_json : json_decode((string) $version->graph_json, true);
        return is_array($graph) ? $graph : ['nodes' => [], 'edges' => []];
    }

    private function publishedVersionId(int $companyId): ?int
    {
        $id = DB::table('company_org_architectures')->where('company_id', $companyId)->value('published_version_id');
        return $id === null ? null : (int) $id;
    }

    private function index(array $nodes): array
    {
        $indexed = [];
        foreach ($nodes as $node) if (is_array($node) && isset($node['id'])) $indexed[(string) $node['id']] = $node;
        return $indexed;
    }

    private function indexEdges(array $edges): array
    {
        $indexed = [];
        foreach ($edges as $index => $edge) {
            if (!is_array($edge)) continue;
            $key = (string) ($edge['id'] ?? (($edge['type'] ?? 'EDGE') . ':' . ($edge['source'] ?? '') . '->' . ($edge['target'] ?? '') . '#' . $index));
            $indexed[$key] = $edge;
        }
        return $indexed;
    }

    private function resolveRecord(int $companyId, array $node): ?array
    {
        $type = (string) ($node['type'] ?? '');
        $table = match ($type) {
            'branch','headquarters','retail_store' => 'branches',
            'warehouse' => 'warehouses',
            'department','sub_department' => 'company_departments',
            'cost_center' => 'company_cost_centers',
            'role' => 'company_roles',
            'employee' => 'employees',
            'user' => 'company_user',
            default => null,
        };
        if (!$table || !Schema::hasTable($table)) return null;

        $data = is_array($node['data'] ?? null) ? $node['data'] : [];
        $id = (int) ($node['entity_id'] ?? $data['user_id'] ?? 0);
        $query = DB::table($table)->where('company_id', $companyId);
        if ($table === 'company_user') {
            if ($id <= 0) return null;
            $query->where('user_id', $id)->where('is_active', true);
        } elseif ($id > 0) {
            $query->where('id', $id);
        } else {
            $code = (string) ($data['code'] ?? $data['role_code'] ?? $node['code'] ?? '');
            if ($code === '') return null;
            $query->where($table === 'company_roles' ? 'role_code' : 'code', $table === 'company_roles' ? strtolower($code) : strtoupper($code));
        }
        if ($table !== 'company_user' && Schema::hasColumn($table, 'is_active')) $query->where('is_active', true);
        $row = $query->first();
        if (!$row) return null;
        $recordId = $table === 'company_user' ? (int) $row->user_id : (int) $row->id;
        $userName = $table === 'company_user'
            ? (string) (DB::table('users')->where('id', $recordId)->value('name') ?? $node['label'] ?? 'User')
            : (string) ($row->name ?? $row->employee_number ?? $node['label'] ?? $type);
        return [
            'type' => $type,
            'table' => $table,
            'company_id' => $companyId,
            'id' => $recordId,
            'code' => (string) ($row->code ?? $row->role_code ?? $recordId),
            'name' => $userName,
            'is_system' => (bool) ($row->is_system ?? false),
            '_table' => $table,
        ];
    }

    private function resolveRecordById(int $companyId, array $item): ?array
    {
        return $this->resolveRecord($companyId, [
            'type' => $item['type'],
            'entity_id' => $item['record_id'],
            'data' => ['code' => $item['record_code']],
            'label' => $item['label'],
        ]);
    }

    private function resolveTargetFromNodeId(int $companyId, string $targetNodeId, mixed $targetNode): ?array
    {
        if (!is_array($targetNode)) return null;
        return $this->resolveRecord($companyId, $targetNode);
    }

    private function dependencies(int $companyId, array $record): array
    {
        $id = (int) $record['id'];
        $table = $record['table'];
        $map = match ($table) {
            'branches' => ['warehouses' => ['branch_id'], 'employees' => ['branch_id'], 'company_departments' => ['branch_id'], 'employee_org_assignments' => ['branch_id'], 'company_user' => ['branch_id'], 'company_user_roles' => ['branch_id'], 'company_org_approval_limits' => ['branch_id']],
            'warehouses' => ['stock_movements' => ['warehouse_id'], 'stock_transfers' => ['source_warehouse_id', 'destination_warehouse_id'], 'company_branch_transfer_routes' => ['source_warehouse_id', 'destination_warehouse_id'], 'warehouse_bins' => ['warehouse_id'], 'warehouse_replenishment_levels' => ['warehouse_id'], 'stock_quarantine_cases' => ['warehouse_id']],
            'company_departments' => ['employee_org_assignments' => ['department_id'], 'company_org_approval_limits' => ['department_id'], 'company_departments' => ['parent_id']],
            'company_roles' => ['company_user_roles' => ['role_code'], 'company_user' => ['role_code']],
            'company_user' => [
                'company_user_roles' => ['user_id'],
                'company_user_permissions' => ['user_id'],
                'employees' => ['user_id'],
                'approval_requests' => ['initiator_user_id'],
                'company_notifications' => ['user_id'],
            ],
            'company_cost_centers' => ['journal_lines' => ['cost_center_id']],
            default => [],
        };
        $counts = [];
        foreach ($map as $dependencyTable => $columns) {
            if (!Schema::hasTable($dependencyTable) || !Schema::hasColumn($dependencyTable, 'company_id')) continue;
            foreach ($columns as $column) {
                if (!Schema::hasColumn($dependencyTable, $column)) continue;
                $value = in_array($dependencyTable . '.' . $column, [
                    'company_user_roles.role_code',
                    'company_user.role_code',
                ], true) ? $record['code'] : $id;
                $counts[$dependencyTable . '.' . $column] = DB::table($dependencyTable)
                    ->where('company_id', $companyId)
                    ->where($column, $value)
                    ->count();
            }
        }
        return $counts;
    }

    private function availableActions(array $record, array $dependencies): array
    {
        $total = array_sum($dependencies);
        return match ($record['table']) {
            'branches','company_departments' => $total > 0 ? ['retain', 'reassign'] : ['retain', 'reassign', 'deactivate'],
            'company_roles' => !empty($record['is_system']) || in_array((string) $record['code'], ['owner', 'admin'], true)
                ? ['retain']
                : ((($dependencies['company_user_roles.role_code'] ?? 0) + ($dependencies['company_user.role_code'] ?? 0) > 0)
                    ? ['retain', 'reassign'] : ['retain', 'deactivate']),
            'company_user' => ['retain'],
            'warehouses','company_cost_centers' => $total > 0 ? ['retain'] : ['retain', 'deactivate'],
            default => ['retain'],
        };
    }

    private function reassignStructuralReferences(int $companyId, array $source, array $target): void
    {
        if ($source['table'] !== $target['table']) {
            throw ValidationException::withMessages(['removal_decisions' => 'A node can only be reassigned to an existing record of the same ERP type.']);
        }
        if ($source['table'] === 'branches') {
            foreach (['warehouses','employees','company_departments','company_cost_centers','company_user','company_user_roles','company_org_approval_limits'] as $table) {
                if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'company_id') || !Schema::hasColumn($table, 'branch_id')) continue;
                $query = DB::table($table)->where('company_id', $companyId)->where('branch_id', $source['id']);
                if (Schema::hasColumn($table, 'is_active')) $query->where('is_active', true);
                if ($table === 'company_user_roles') $query->where('is_active', true);
                $query->update(['branch_id' => $target['id'], 'updated_at' => now()]);
            }
            if (Schema::hasTable('employee_org_assignments')) {
                DB::table('employee_org_assignments')->where('company_id', $companyId)
                    ->where('branch_id', $source['id'])->whereNull('effective_until')
                    ->update(['branch_id' => $target['id'], 'updated_at' => now()]);
            }
            return;
        }
        if ($source['table'] === 'company_departments') {
            if (Schema::hasTable('employee_org_assignments')) {
                DB::table('employee_org_assignments')->where('company_id', $companyId)
                    ->where('department_id', $source['id'])->whereNull('effective_until')
                    ->update(['department_id' => $target['id'], 'updated_at' => now()]);
            }
            if (Schema::hasTable('company_org_approval_limits')) {
                DB::table('company_org_approval_limits')->where('company_id', $companyId)
                    ->where('department_id', $source['id'])->where('is_active', true)
                    ->update(['department_id' => $target['id'], 'updated_at' => now()]);
            }
            if (Schema::hasColumn('company_departments', 'parent_id')) {
                DB::table('company_departments')->where('company_id', $companyId)->where('parent_id', $source['id'])->update(['parent_id' => $target['id'], 'updated_at' => now()]);
            }
            return;
        }
        if ($source['table'] === 'company_roles') {
            $oldCode = (string) $source['code'];
            $newCode = (string) $target['code'];
            foreach (DB::table('company_user_roles')
                ->where('company_id', $companyId)
                ->where('role_code', $oldCode)
                ->where('is_active', true)
                ->get() as $assignment) {
                $existing = DB::table('company_user_roles')
                    ->where('company_id', $companyId)
                    ->where('user_id', $assignment->user_id)
                    ->where('role_code', $newCode)
                    ->first();
                if ($existing && $existing->branch_id !== null && $assignment->branch_id !== null
                    && (int) $existing->branch_id !== (int) $assignment->branch_id) {
                    throw ValidationException::withMessages(['removal_decisions' => 'The existing replacement role has a different branch scope. Reconcile the membership scope before reassignment.']);
                }
                if ($existing) {
                    DB::table('company_user_roles')->where('id', $existing->id)->update([
                        'branch_id' => $existing->branch_id ?? $assignment->branch_id,
                        'is_primary' => (bool) $existing->is_primary || (bool) $assignment->is_primary,
                        'is_active' => true,
                        'org_graph_managed' => (bool) ($existing->org_graph_managed ?? false) || (bool) ($assignment->org_graph_managed ?? false),
                        'assigned_by' => $assignment->assigned_by ?? $existing->assigned_by,
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('company_user_roles')->insert([
                        'company_id' => $companyId,
                        'user_id' => $assignment->user_id,
                        'role_code' => $newCode,
                        'branch_id' => $assignment->branch_id,
                        'is_primary' => (bool) $assignment->is_primary,
                        'is_active' => true,
                        'org_graph_managed' => (bool) ($assignment->org_graph_managed ?? false),
                        'assigned_by' => $assignment->assigned_by,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                // Mark the original assignment inactive; never rewrite its role
                // code, so the earlier assignment remains auditable.
                DB::table('company_user_roles')->where('id', $assignment->id)->update([
                    'is_active' => false,
                    'is_primary' => false,
                    'updated_at' => now(),
                ]);
                $membership = DB::table('company_user')->where('company_id', $companyId)
                    ->where('user_id', $assignment->user_id)->where('is_active', true)->first();
                if ($membership && (string) $membership->role_code === $oldCode) {
                    DB::table('company_user')->where('company_id', $companyId)->where('user_id', $assignment->user_id)
                        ->update(['role_code' => $newCode, 'branch_id' => $assignment->branch_id, 'updated_at' => now()]);
                }
            }
        }
    }

    private function deactivate(array $source): void
    {
        if (!Schema::hasColumn($source['table'], 'is_active')) {
            throw ValidationException::withMessages(['removal_decisions' => 'This ERP record has no reversible active-state field and cannot be deactivated by the graph.']);
        }
        DB::table($source['table'])
            ->where('company_id', $source['company_id'])
            ->where('id', $source['id'])
            ->update(['is_active' => false, 'updated_at' => now()]);
    }
}
