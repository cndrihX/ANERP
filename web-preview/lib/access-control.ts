export const DEMO_MODULES = [
  { key: "sales", label: "Sales & receivables", href: "/dashboard/sales" },
  { key: "inventory", label: "Inventory", href: "/dashboard/inventory" },
  { key: "procurement", label: "Procurement", href: "/dashboard/procurement" },
  { key: "finance", label: "Finance", href: "/dashboard/finance" },
  { key: "people", label: "HR & Payroll", href: "/dashboard/people" },
  { key: "customers", label: "Customers", href: "/dashboard/customers" },
  { key: "suppliers", label: "Suppliers", href: "/dashboard/suppliers" },
  { key: "warehouses", label: "Warehouses", href: "/dashboard/warehouses" },
  { key: "reports", label: "Reports", href: "/dashboard/reports" },
] as const;

export type DemoModuleKey = (typeof DEMO_MODULES)[number]["key"];

const ADMIN_MODULES: DemoModuleKey[] = DEMO_MODULES.map((module) => module.key);
const EMPLOYEE_MODULES: DemoModuleKey[] = DEMO_MODULES.map((module) => module.key);
const VIEWER_MODULES: DemoModuleKey[] = ["sales", "inventory", "reports"];

export function getDemoModuleAccess(roleCode: string): DemoModuleKey[] {
  switch (roleCode) {
    case "owner":
      return [...ADMIN_MODULES];
    case "employee":
      return [...EMPLOYEE_MODULES];
    case "viewer":
    default:
      return [...VIEWER_MODULES];
  }
}

/** Only demo administrators may see monetary totals, payroll values and sensitive personal fields. */
export function canViewSensitiveDemoData(roleCode: string): boolean {
  return roleCode === "owner" || roleCode === "admin";
}

export function getDemoRoleLabel(roleCode: string): string {
  switch (roleCode) {
    case "owner": return "Demo administrator";
    case "employee": return "Demo employee";
    default: return "Demo viewer";
  }
}

export function isDemoModuleKey(value: string): value is DemoModuleKey {
  return DEMO_MODULES.some((module) => module.key === value);
}

export function getDemoModuleLabel(key: DemoModuleKey): string {
  return DEMO_MODULES.find((module) => module.key === key)?.label ?? "Workspace";
}
