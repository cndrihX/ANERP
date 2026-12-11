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
            ];
        }

        $modules = array_values(array_filter(CompanyModuleCatalog::all(), static fn (array $module): bool =>
            in_array($module['key'], self::MODULES, true)
        ));

        return view('companies.approval-policies', [
            'company' => $company,
            'modules' => $modules,
            'roles' => CompanyRoleService::definitions((int) $company->id),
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
                        if (!is_array($approverInput) || !is_array($directInput) || !is_array($stageInput)
                            || count($approverInput) > 100 || count($directInput) > 100 || count($stageInput) > 4) {
                            throw ValidationException::withMessages(['policies' => 'Approval roles must be submitted as valid role selection lists (up to four ordered stages).']);
                        }
                        $required = filter_var($input['approval_required'] ?? false, FILTER_VALIDATE_BOOL);
                        $approverRoles = array_values(array_unique(array_filter($approverInput, 'is_string')));
                        $directRoles = array_values(array_unique(array_filter($directInput, 'is_string')));
                        $stageRoles = [];
                        $stageGapFound = false;
                        foreach (range(0, 3) as $stagePosition) {
                            $stageRole = $stageInput[$stagePosition] ?? '';
                            $stageRole = is_string($stageRole) ? trim($stageRole) : '';
                            if ($stageRole === '') {
                                $stageGapFound = true;
                                continue;
                            }
                            if ($stageGapFound) {
                                throw ValidationException::withMessages([
                                    'policies' => 'Approval stages must be consecutive. Fill Stage 1 before selecting Stage 2, and so on.',
                                ]);
                            }
                            $stageRoles[] = $stageRole;
                        }

                        if (count($stageRoles) !== count(array_unique($stageRoles))) {
                            throw ValidationException::withMessages(['policies' => 'Each approval stage must use a different company role.']);
                        }
                        if ($stageRoles !== [] && !$required) {
                            throw ValidationException::withMessages(['policies' => 'Ordered approval stages require the approval workflow to be enabled.']);
                        }
                        $directStageOverlap = array_intersect($stageRoles, array_diff($directRoles, ['owner', 'admin']));
                        if ($directStageOverlap !== []) {
                            throw ValidationException::withMessages(['policies' => 'A role cannot both bypass approval and be a required approval stage. Remove the role from the direct-action list.']);
                        }

                        $unknown = array_values(array_diff(array_merge($approverRoles, $directRoles, $stageRoles), $roleCodes));
                        if ($unknown !== []) {
                            throw ValidationException::withMessages(['policies' => 'An approval or direct-action role is no longer active. Reload this page and choose an active company role.']);
                        }

                        $approverPermission = 'approval.manage.' . $module['key'];
                        foreach (array_values(array_unique(array_merge($approverRoles, $stageRoles))) as $roleCode) {
                            if (in_array($roleCode, ['owner', 'admin'], true)) continue;
                            $permissions = CompanyRoleService::effectivePermissions((int) $company->id, $roleCode);
                            if (!in_array('*', $permissions, true) && !in_array($approverPermission, $permissions, true)) {
                                throw ValidationException::withMessages([
                                    CompanyRoleService::displayName($roleCode, (int) $company->id)
                                        . ' cannot approve ' . $module['name'] . ' actions because that role has not been granted ' . $approverPermission . '.',
                                ]);
                            }
                        }

                        if ($required && $approverRoles === [] && $stageRoles === []) {
                            throw ValidationException::withMessages(['policies' => 'Every approval-required action must have at least one eligible approver role or an ordered approval stage.']);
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
