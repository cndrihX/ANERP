<?php

namespace App\\Support;

use Illuminate\\Support\\Facades\\DB;

final class CompanyDepartmentCatalog
{
    /** Standard department ownership. ERP module permissions remain independent. */
    public static function all(): array
    {
        return [
            'finance' => ['label' => 'Finance', 'modules' => ['finance', 'payroll']],
            'hr' => ['label' => 'Human Resources', 'modules' => ['hr']],
            'sales' => ['label' => 'Sales', 'modules' => ['sales']],
            'procurement' => ['label' => 'Procurement', 'modules' => ['procurement']],
            'it' => ['label' => 'Information Technology', 'modules' => ['company', 'integrations']],
            'audit' => ['label' => 'Audit', 'modules' => ['audit']],
            'marketing' => ['label' => 'Marketing', 'modules' => ['merchandising']],
            'retail' => ['label' => 'Retail', 'modules' => ['sales']],
            'logistics' => ['label' => 'Logistics & Warehouse', 'modules' => ['inventory', 'procurement', 'sales']],
        ];
    }

    public static function labels(): array
    {
        return array_map(static fn (array $department): string => $department['label'], self::all());
    }

    public static function label(string $code): string
    {
        return self::all()[$code]['label'] ?? 'Unassigned';
    }

    public static function normaliseLegacy(?string $department): ?string
    {
        $value = strtolower(trim((string) $department));
        return match ($value) {
            'finance', 'payroll', 'finance & accounting', 'finance and accounting' => 'finance',
            'hr', 'human resources', 'people & culture' => 'hr',
            'sales', 'sales & retail' => 'sales',
            'procurement', 'purchasing' => 'procurement',
            'it', 'information technology', 'technology' => 'it',
            'audit', 'audit & investigations' => 'audit',
            'marketing', 'merchandising' => 'marketing',
            'retail', 'store operations' => 'retail',
            'logistics', 'logistics & warehouse', 'warehouse', 'inventory' => 'logistics',
            default => null,
        };
    }

    public static function departmentForRole(string $roleCode): ?string
    {
        return match ($roleCode) {
            'finance_hod','finance_manager_gl','finance_manager_ap','finance_manager_ar','finance_manager','accountant','cost_controller',
            'payroll_hod','payroll_manager','payroll_staff' => 'finance',
            'hr_hod','hr_manager','hr_staff','hr_payroll_hod' => 'hr',
            'sales_hod','sales_rsm','sales_manager','sales_staff','sales_cashier','sales_approver' => 'sales',
            'procurement_hod','procurement_manager','procurement_approver','purchasing_staff' => 'procurement',
            'it_hod','it_manager','it_staff' => 'it',
            'audit_hod','audit_manager','audit_staff' => 'audit',
            'marketing_hod','marketing_manager','marketing_staff','merchandising_hod','merchandising_manager','merchandising_staff' => 'marketing',
            'retail_hod','retail_manager','retail_staff' => 'retail',
            'logistics_hod','logistics_manager','logistics_staff','warehouse_hod','warehouse_manager','warehouse_staff','dispatch_staff','receiving_staff','inventory_manager' => 'logistics',
            default => null,
        };
    }

    public static function roleBelongsToDepartment(int $companyId, string $roleCode, string $departmentCode): bool
    {
        if (in_array($roleCode, ['employee','employee_self_service','former_employee'], true)) return true;
        $department = DB::table('company_roles')
            ->where('company_id', $companyId)
            ->where('role_code', $roleCode)
            ->where('is_active', true)
            ->value('department_code');
        if (is_string($department) && $department !== '') return $department === $departmentCode;
        return self::departmentForRole($roleCode) === $departmentCode;
    }
}
