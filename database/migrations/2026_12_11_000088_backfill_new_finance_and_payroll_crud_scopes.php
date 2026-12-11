<?php

use App\Support\CompanyModuleCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Existing tenants already have the one-time crud.configured marker, so
        // ensureDefaults() will not derive grants for newly introduced scopes.
        // Backfill only built-in/system roles, deriving the new submodule grants
        // from their existing legacy module permissions. Custom roles and all
        // explicit user overrides are left untouched.
        $scopeCodes = [
            'crud.finance.journals.read',
            'crud.finance.journals.create',
            'crud.finance.journals.update',
            'crud.finance.bills.read',
            'crud.finance.bills.create',
            'crud.finance.bills.update',
            'crud.finance.invoices.read',
            'crud.finance.invoices.create',
            'crud.finance.invoices.update',
            'crud.payroll.runs.read',
            'crud.payroll.runs.create',
            'crud.payroll.runs.update',
        ];

        DB::table('company_roles')
            ->where('is_system', true)
            ->orderBy('id')
            ->chunkById(200, function ($roles) use ($scopeCodes): void {
                foreach ($roles as $role) {
                    $permissions = is_array($role->permissions)
                        ? $role->permissions
                        : (json_decode((string) $role->permissions, true) ?: []);
                    if (in_array('*', $permissions, true)) continue;

                    $derived = array_values(array_intersect(
                        CompanyModuleCatalog::defaultCrudPermissions($permissions),
                        $scopeCodes
                    ));
                    $merged = array_values(array_unique(array_merge($permissions, $derived)));

                    if ($merged !== $permissions) {
                        DB::table('company_roles')->where('id', $role->id)->update([
                            'permissions' => json_encode($merged, JSON_THROW_ON_ERROR),
                            'updated_at' => now(),
                        ]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Do not revoke permissions on rollback: administrators may have
        // subsequently relied on or refined these explicit role grants.
    }
};
