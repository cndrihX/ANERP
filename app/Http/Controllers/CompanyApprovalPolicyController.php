<?php

namespace App\Http\Controllers;

use App\Services\CompanyApprovalPolicyService;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use App\Support\CompanyRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CompanyApprovalPolicyController extends Controller
{
    private const MODULES = ['finance', 'hr', 'payroll', 'sales', 'inventory', 'procurement', 'merchandising'];

    private function company(Request $request, bool $manage = true): object
    {
        if ($manage) CompanyAuthorizer::requirePermission($request, 'approval.policies.manage');
        else CompanyAuthorizer::requirePermission($request, 'crud.company.approval-policies.read');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        return $request->attributes->get('activeCompany');
    }

    public function index(Request $request, CompanyApprovalPolicyService $policies)
    {
        $company = $this->company($request, false);
        $policies->ensureDefaults((int) $company->id);
        $rows = DB::table('company_approval_policies')->where('company_id', $company->id)->get();
        $map = [];
        foreach ($rows as $row) {
            $map[$row->module_key . '.' . $row->submodule_key . '.' . $row->action_key] = [
                'approval_required' => (bool) $row->approval_required,
                'approver_role_codes' => is_array($row->approver_role_codes) ? $row->approver_role_codes : (json_decode((string) $row->approver_role_codes, true) ?: []),
                'direct_role_codes' => is_array($row->direct_role_codes) ? $row->direct_role_codes : (json_decode((string) $row->direct_role_codes, true) ?: []),
                'approval_stage_role_codes' => is_array($row->approval_stage_role_codes ?? null) ? $row->approval_stage_role_codes : (json_decode((string) ($row->approval_stage_role_codes ?? '[]'), true) ?: []),
                'approver_user_ids' => is_array($row->approver_user_ids ?? null) ? $row->approver_user_ids : (json_decode((string) ($row->approver_user_ids ?? '[]'), true) ?: []),
                'approval_stage_user_ids' => is_array($row->approval_stage_user_ids ?? null) ? $row->approval_stage_user_ids : (json_decode((string) ($row->approval_stage_user_ids ?? '[]'), true) ?: []),
            ];
        }

        $modules = array_values(array_filter(CompanyModuleCatalog::all(), static fn (array $module): bool =>
            in_array($module['key'], self::MODULES, true)
        ));
        $companyUsers = DB::table('company_user')
            ->join('users', 'users.id', '=', 'company_user.user_id')
            ->leftJoin('company_roles', function ($join) use ($company): void {
                $join->on('company_roles.company_id', '=', 'company_user.company_id')
                    ->on('company_roles.role_code', '=', 'company_user.role_code');
            })
            ->where('company_user.company_id', $company->id)
            ->where('company_user.is_active', true)
            ->where('users.is_active', true)
            ->select(['users.id','users.name','users.email','company_user.role_code','company_roles.department_code'])
            ->orderBy('company_roles.department_code')
            ->orderBy('users.name')
            ->get();

        return view('companies.approval-policies', [
            'company' => $company,
            'modules' => $modules,
            'roles' => CompanyRoleService::definitions((int) $company->id),
            'companyUsers' => $companyUsers,
            'policies' => $map,
        ]);
    }

    public function update(Request $request)
    {
        $company = $this->company($request);
        $roles = CompanyRoleService::definitions((int) $company->id);
        $roleCodes = array_column($roles, 'code');
        $data = $request->validate([
            'policies' => ['required', 'array'],
        ]);

        DB::transaction(function () use ($request, $company, $data, $roleCodes): void {
            foreach (CompanyModuleCatalog::all() as $module) {
                if (!in_array($module['key'], self::MODULES, true)) continue;
                foreach ($module['submodules'] as $submodule) {
                    foreach (['create', 'update', 'delete'] as $action) {
                        $input = $data['policies'][$module['key']][$submodule['key']][$action] ?? [];
                        if (!is_array($input)) {
                            throw ValidationException::withMessages(['policies' => 'Invalid approval policy payload. Refresh the page and submit again.']);
                        }
                        $approverInput = $input['approver_roles'] ?? [];
                        $directInput = $input['direct_roles'] ?? [];
                        $stageInput = $input['stage_roles'] ?? [];
                        $approverUserInput = $input['approver_users'] ?? [];
                        $stageUserInput = $input['stage_users'] ?? [];
                        if (!is_array($approverInput) || !is_array($directInput) || !is_array($stageInput)
                            || !is_array($approverUserInput) || !is_array($stageUserInput)
                            || count($approverInput) > 100 || count($directInput) > 100
                            || count($stageInput) > 4 || count($stageUserInput) > 4 || count($approverUserInput) > 2) {
                            throw ValidationException::withMessages(['policies' => 'Choose valid roles and up to two named approvers or up to four ordered approval stages.']);
                        }
                        $required = filter_var($input['approval_required'] ?? false, FILTER_VALIDATE_BOOL);
                        $approverRoles = array_values(array_unique(array_filter($approverInput, 'is_string')));
                        $directRoles = array_values(array_unique(array_filter($directInput, 'is_string')));
                        $approverUsers = array_values(array_unique(array_filter(array_map('intval', $approverUserInput), static fn (int $id): bool => $id > 0)));
                        if (count($approverUsers) > 2) {
                            throw ValidationException::withMessages(['policies' => 'Select no more than two named people for the normal approval queue.']);
                        }
                        $stageRoles = [];
                        $stageUsers = [];
                        $stageGapFound = false;
                        $stageStarted = false;
                        foreach (range(0, 3) as $stagePosition) {
                            $stageRole = $stageInput[$stagePosition] ?? '';
                            $stageRole = is_string($stageRole) ? trim($stageRole) : '';
                            $userList = $stageUserInput[$stagePosition] ?? [];
                            if (!is_array($userList) || count($userList) > 2) {
                                throw ValidationException::withMessages(['policies' => 'Each approval stage can have at most two named approvers.']);
                            }
                            $stageUserIds = array_values(array_unique(array_filter(array_map('intval', $userList), static fn (int $id): bool => $id > 0)));
                            $hasStage = $stageRole !== '' || $stageUserIds !== [];
                            if (!$hasStage) {
                                if ($stageStarted) $stageGapFound = true;
                                continue;
                            }
                            if ($stageGapFound) {
                                throw ValidationException::withMessages([
                                    'policies' => 'Approval stages must be consecutive. Fill Stage 1 before selecting Stage 2, and so on.',
                                ]);
                            }
                            if ($stageRole !== '' && $stageUserIds !== []) {
                                throw ValidationException::withMessages(['policies' => 'A stage must use either a role or named people. Named people override the role selector for that stage.']);
                            }
                            $stageStarted = true;
                            $stageRoles[] = $stageRole;
                            $stageUsers[] = $stageUserIds;
                        }
                        if ($stageRoles !== [] && $approverUsers !== []) {
                            throw ValidationException::withMessages(['policies' => 'Use either named approvers or ordered approval stages, not both in the same rule.']);
                        }
                        $allStageUserIds = array_merge([], ...$stageUsers);
                        if (count($allStageUserIds) !== count(array_unique($allStageUserIds))) {
                            throw ValidationException::withMessages(['policies' => 'The same person cannot approve more than one stage in a single request.']);
                        }

                        $nonEmptyStageRoles = array_values(array_filter($stageRoles, static fn (string $role): bool => $role !== ''));
                        if (count($nonEmptyStageRoles) !== count(array_unique($nonEmptyStageRoles))) {
                            throw ValidationException::withMessages(['policies' => 'Each approval stage must use a different company role.']);
                        }
                        if ($stageRoles !== [] && !$required) {
                            throw ValidationException::withMessages(['policies' => 'Ordered approval stages require the approval workflow to be enabled.']);
                        }
                        $directStageOverlap = array_intersect($stageRoles, array_diff($directRoles, ['owner', 'admin']));
                        if ($directStageOverlap !== []) {
                            throw ValidationException::withMessages(['policies' => 'A role cannot both bypass approval and be a required approval stage. Remove the role from the direct-action list.']);
                        }

                        $unknown = array_values(array_diff(array_merge($approverRoles, $directRoles, array_filter($stageRoles)), $roleCodes));
                        if ($unknown !== []) {
                            throw ValidationException::withMessages(['policies' => 'An approval or direct-action role is no longer active. Reload this page and choose an active company role.']);
                        }

                        $approverPermission = 'approval.manage.' . $module['key'];
                        foreach (array_values(array_unique(array_merge($approverRoles, array_filter($stageRoles)))) as $roleCode) {
                            if (in_array($roleCode, ['owner', 'admin'], true)) continue;
                            $permissions = CompanyRoleService::effectivePermissions((int) $company->id, $roleCode);
                            if (!in_array('*', $permissions, true) && !in_array($approverPermission, $permissions, true)) {
                                throw ValidationException::withMessages([
                                    CompanyRoleService::displayName($roleCode, (int) $company->id)
                                        . ' cannot approve ' . $module['name'] . ' actions because that role has not been granted ' . $approverPermission . '.',
                                ]);
                            }
                        }

                        $selectedUserIds = array_values(array_unique(array_merge($approverUsers, $allStageUserIds)));
                        if ($selectedUserIds !== []) {
                            $members = DB::table('company_user')
                                ->join('users', 'users.id', '=', 'company_user.user_id')
                                ->where('company_user.company_id', $company->id)
                                ->where('company_user.is_active', true)
                                ->where('users.is_active', true)
                                ->whereIn('company_user.user_id', $selectedUserIds)
                                ->get(['company_user.user_id','company_user.role_code','users.name']);
                            if ($members->count() !== count($selectedUserIds)) {
                                throw ValidationException::withMessages(['policies' => 'Every named approver must be an active member of this company.']);
                            }
                            foreach ($members as $member) {
                                if (in_array($member->role_code, ['owner', 'admin'], true)) continue;
                                $permissions = CompanyRoleService::effectivePermissions((int) $company->id, (string) $member->role_code);
                                if (!in_array('*', $permissions, true) && !in_array($approverPermission, $permissions, true)) {
                                    throw ValidationException::withMessages([
                                        $member->name . ' cannot approve ' . $module['name'] . ' actions until their assigned role is granted ' . $approverPermission . '.',
                                    ]);
                                }
                            }
                        }

                        if ($required && $approverRoles === [] && $approverUsers === [] && $stageRoles === [] && $allStageUserIds === []) {
                            throw ValidationException::withMessages(['policies' => 'Every approval-required action must have at least one eligible role, named approver or ordered approval stage.']);
                        }

                        $directRoles = array_values(array_unique(array_merge(['owner', 'admin'], $directRoles)));
                        DB::table('company_approval_policies')->updateOrInsert(
                            [
                                'company_id' => $company->id,
                                'module_key' => $module['key'],
                                'submodule_key' => $submodule['key'],
                                'action_key' => $action,
                            ],
                            [
                                'approval_required' => $required,
                                'approver_role_codes' => json_encode($approverRoles, JSON_THROW_ON_ERROR),
                                'direct_role_codes' => json_encode($directRoles, JSON_THROW_ON_ERROR),
                                'approval_stage_role_codes' => $stageRoles === [] ? null : json_encode($stageRoles, JSON_THROW_ON_ERROR),
                                'approver_user_ids' => $approverUsers === [] ? null : json_encode($approverUsers, JSON_THROW_ON_ERROR),
                                'approval_stage_user_ids' => $stageUsers === [] ? null : json_encode($stageUsers, JSON_THROW_ON_ERROR),
                                'updated_by' => $request->user()->id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]
                        );
                    }
                }
            }

            DB::table('audit_events')->insert([
                'company_id' => $company->id,
                'user_id' => $request->user()->id,
                'event' => 'COMPANY DEPARTMENT APPROVAL POLICIES UPDATED',
                'auditable_type' => 'company_approval_policies',
                'auditable_id' => null,
                'before_data' => null,
                'after_data' => json_encode(['policy_count' => count(self::MODULES)], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return redirect()->route('company.approval-policies.index')->with('status', 'Department approval rules updated. New requests will use the saved role policies.');
    }
}
