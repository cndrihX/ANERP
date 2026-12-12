<?php

namespace App\Http\Controllers;

use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use App\Support\CompanyPermissionMap;
use App\Support\CompanyRoleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CompanyRoleController extends Controller
{
    private function company(Request $request, bool $manage = true): object
    {
        if ($manage) {
            CompanyAuthorizer::requirePermission($request, 'users.manage');
            CompanyAuthorizer::requirePermission($request, 'roles.manage');
            $membership = $request->user()->companies()
                ->where('companies.id', CompanyAuthorizer::activeCompanyId($request))
                ->wherePivot('is_active', true)->first();
            abort_unless(in_array($membership?->pivot?->role_code, ['owner', 'admin', 'company_admin'], true),
                403, 'Only the Company System Administrator can create or customise company roles.');
        } else {
            CompanyAuthorizer::requirePermission($request, 'crud.company.roles.read');
        }
        CompanyAuthorizer::requireCompanyWideAccess($request);

        $company = $request->attributes->get('activeCompany');
        CompanyRoleService::ensureDefaults((int) $company->id);

        return $company;
    }

    public function index(Request $request)
    {
        $company = $this->company($request, false);
        CompanyRoleService::ensureDefaults((int) $company->id);

        $modules = CompanyModuleCatalog::all();
        $catalogued = [];
        foreach ($modules as $module) {
            foreach ($module['submodules'] as $submodule) {
                foreach ($submodule['permissions'] as $permission) {
                    $catalogued[$permission] = true;
                }
            }
        }

        return view('companies.roles', [
            'company' => $company,
            'roles' => CompanyRoleService::definitions((int) $company->id),
            'modules' => $modules,
            'allPermissions' => CompanyPermissionMap::permissionCodes(),
            'additionalPermissions' => array_values(array_filter(array_diff(
                CompanyPermissionMap::permissionCodes(),
                array_keys($catalogued)
            ), static fn (string $permission): bool => !str_starts_with($permission, 'crud.'))),
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company($request);
        $data = $this->validatedRole($request);
        $slug = Str::slug($data['name'], '_');
        $code = 'custom_' . trim($slug, '_');
        $code = substr($code, 0, 80);

        if ($code === 'custom_' || in_array($code, CompanyRoleService::roleCodes((int) $company->id), true)) {
            throw ValidationException::withMessages([
                'name' => 'A role with this name already exists. Choose a different role name.',
            ]);
        }

        DB::transaction(function () use ($company, $data, $code, $request): void {
            DB::table('company_roles')->insert([
                'company_id' => $company->id,
                'role_code' => $code,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'permissions' => json_encode($data['permissions']),
                'is_system' => false,
                'is_active' => true,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->audit($company->id, $request, 'COMPANY ROLE CREATED', $code, [
                'name' => $data['name'],
                'permissions' => $data['permissions'],
            ]);
        });

        return redirect()->route('company.roles.index')->with('status', 'Custom role created.');
    }

    public function update(Request $request, string $roleCode)
    {
        $company = $this->company($request);
        abort_if(in_array($roleCode, ['owner', 'admin'], true), 403, 'The owner and administrator security roles cannot be edited.');

        $role = DB::table('company_roles')
            ->where('company_id', $company->id)
            ->where('role_code', $roleCode)
            ->where('is_active', true)
            ->first();
        abort_unless($role, 404);

        $data = $this->validatedRole($request);
        $previousPermissions = is_array($role->permissions) ? $role->permissions : (json_decode((string) $role->permissions, true) ?: []);
        DB::transaction(function () use ($company, $request, $role, $roleCode, $data, $previousPermissions): void {
            DB::table('company_roles')
                ->where('company_id', $company->id)
                ->where('role_code', $roleCode)
                ->update([
                    'name' => $data['name'],
                    'description' => $data['description'] ?? null,
                    'permissions' => json_encode($data['permissions']),
                    'updated_by' => $request->user()->id,
                    'updated_at' => now(),
                ]);

            $this->audit($company->id, $request, 'COMPANY ROLE UPDATED', $roleCode, [
                'previous_name' => $role->name,
                'previous_permissions' => $previousPermissions,
                'name' => $data['name'],
                'permissions' => $data['permissions'],
            ]);
        });

        return redirect()->route('company.roles.index')->with('status', 'Role name and module permissions updated.');
    }

    public function destroy(Request $request, string $roleCode)
    {
        $company = $this->company($request);
        $role = DB::table('company_roles')
            ->where('company_id', $company->id)
            ->where('role_code', $roleCode)
            ->where('is_active', true)
            ->first();
        abort_unless($role, 404);
        abort_if((bool) $role->is_system, 409, 'Built-in role profiles cannot be deleted. You can rename and customise their permissions.');

        $assigned = DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('role_code', $roleCode)
            ->exists();
        $invited = DB::table('company_invitations')
            ->where('company_id', $company->id)
            ->where('role_code', $roleCode)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->exists();

        abort_if($assigned || $invited, 409, 'This role is assigned to a member or pending invitation. Reassign or revoke those memberships first.');

        DB::transaction(function () use ($company, $request, $role, $roleCode): void {
            DB::table('company_roles')
                ->where('company_id', $company->id)
                ->where('role_code', $roleCode)
                ->delete();

            $this->audit($company->id, $request, 'COMPANY ROLE DELETED', $roleCode, [
                'name' => $role->name,
            ]);
        });

        return redirect()->route('company.roles.index')->with('status', 'Custom role deleted.');
    }

    private function validatedRole(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['nullable', 'array', 'max:100'],
            'permissions.*' => ['string', Rule::in(CompanyPermissionMap::permissionCodes())],
        ]);

        $data['permissions'] = array_values(array_unique($data['permissions'] ?? []));

        $notDelegable = array_values(array_filter(
            $data['permissions'],
            static fn (string $permission): bool => !CompanyAuthorizer::hasPermission($request, $permission),
        ));
        if ($notDelegable !== []) {
            throw ValidationException::withMessages([
                'permissions' => 'You can only assign permissions that your own company role grants. A Company Owner or Administrator must delegate higher-level approval or administration permissions.',
            ]);
        }

        $data['permissions'][] = 'crud.configured';
        return $data;
    }

    private function audit(int $companyId, Request $request, string $event, string $roleCode, array $details): void
    {
        DB::table('audit_events')->insert([
            'company_id' => $companyId,
            'user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => 'company_roles',
            'auditable_id' => null,
            'before_data' => null,
            'after_data' => json_encode(['role_code' => $roleCode] + $details),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
