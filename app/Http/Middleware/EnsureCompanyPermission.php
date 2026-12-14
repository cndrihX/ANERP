<?php

namespace App\Http\Middleware;

use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyPermission
{
    private function permissionFor(Request $request): ?string
    {
        $path = '/' . ltrim($request->path(), '/');
        $method = strtoupper($request->method());
        $routeName = (string) ($request->route()?->getName() ?? '');
        if (str_starts_with($routeName, 'mfa.')) return null;
        if (CompanyModuleCatalog::usesDedicatedControllerGuard($routeName)) return null;

        // Employee offboarding is governed by the HR HOD + dedicated delete
        // grant in CompanyGovernanceController, not by company-wide settings.
        if (preg_match('~^/company/governance/employees/[0-9]+/deletion-request$~', $path) === 1) {
            return null;
        }

        // Leave types are a normal Leave submodule create operation. Leave
        // applications retain their separate employee submit permission.
        if ($path === '/hr/leave-types' && $method !== 'GET') {
            return null;
        }
        if ($path === '/hr/leave' && $method === 'POST') {
            // Employee self-service submissions use hr.leave.submit, while
            // HR staff use crud.hr.leave.create. The controller resolves the
            // active role and enforces the correct grant for each actor.
            return null;
        }
        // Let the tenant-scoped controller look up sensitive resources first;
        // foreign IDs must return 404 before a role denial can reveal existence.
        $viewPermissions = CompanyModuleCatalog::viewPermissionsForRequest($request);
        if ($viewPermissions !== []) {
            $firstSegment = explode('/', trim($path, '/'))[0] ?? '';
            if ($firstSegment === 'reports' && str_contains($path, '/export')) return 'reports.export';
            return $viewPermissions[0];
        }
        if (in_array($routeName, ['finance.journals.post', 'payroll.approve'], true)) {
            return $routeName === 'finance.journals.post' ? 'finance.view' : 'payroll.view';
        }
        $segments = trim($path, '/') === '' ? [] : explode('/', trim($path, '/'));
        $first = $segments[0] ?? '';

        // Separate departmental audit routes from Company Administration's full audit.
        if ($first === 'audit') {
            $scope = $segments[1] ?? '';
            if ($scope === '') return '__audit_index__';
            return in_array($scope, CompanyModuleCatalog::auditScopes(), true) ? 'audit.view.' . $scope : '__deny__';
        }

        // Normal create/update/delete rights come from the submodule CRUD
        // matrix. Keep separate business permissions for approval/posting,
        // leave decisions, reconciliation and other controlled workflow actions.
        $crudScope = CompanyModuleCatalog::moduleScopeForPath($path);
        $controlledOperation = preg_match('~/(approve|post|finalise|finalize|authorise|authorize|decision|reject|reverse|void|cancel|reconcile|refund|verify|activate|revoke|dispatch|fulfill|fulfil|receive|transfer|transfers|submit|match|run|rotate-endpoint|certify)(/|$)~i', $path) === 1;
        if ($crudScope && !$controlledOperation && !str_contains($path, '/leave')) {
            return null;
        }

        // Utility pages are deliberately reachable while the licence is valid,
        // but are not assigned to an operational module.
        if (in_array($first, ['', 'dashboard', 'help', 'mfa', 'profile', 'account', 'notifications', 'approvals', 'workspace', 'logout', 'license'], true)) {
            return null;
        }

        if ($first === 'company') {
            if (str_starts_with($path, '/company/users') || str_starts_with($path, '/company/invitations')) return 'users.manage';
            if (str_starts_with($path, '/company/roles')) return 'roles.manage';
            if (str_contains($path, '/audit')) return 'audit.view';
            return 'company.settings.manage';
        }
        if ($first === 'audit') return 'audit.view';
        if ($first === 'reports') return str_contains($path, '/export') ? 'reports.export' : 'reports.view';

        if (in_array($first, ['finance', 'accounting', 'banking'], true)) {
            if (preg_match('~/(fx|foreign-exchange)/.+/(approve|post)$~', $path)) return 'finance.fx.approve';
            if (preg_match('~/(approve|post|finalise|finalize|reverse|void)$~', $path)) return 'finance.post';
            if (str_contains($path, 'reconcil')) return $method === 'GET' ? 'finance.view' : 'finance.reconcile';
            return $method === 'GET' ? 'finance.view' : 'finance.create';
        }

        if (in_array($first, ['procurement', 'purchasing', 'purchase-orders', 'suppliers'], true)) {
            if (preg_match('~/(approve|authorise|authorize)$~', $path)) return 'procurement.approve';
            if (str_contains($path, '/receive')) return 'procurement.receive';
            if (str_contains($path, '/submit')) return 'procurement.submit';
            return $method === 'GET' ? 'procurement.view' : 'procurement.create';
        }

        if ($first === 'merchandising') {
            if (preg_match('~/(approve|publish)$~', $path)) return 'merchandising.approve';
            return $method === 'GET' ? 'merchandising.view' : 'merchandising.create';
        }

        if ($first === 'payroll') {
            if (preg_match('~/(approve|finalise|finalize|post)$~', $path)) return 'payroll.approve';
            return $method === 'GET' ? 'payroll.view' : 'payroll.create';
        }

        if ($first === 'hr') {
            if (str_contains($path, '/leave') && preg_match('~/(approve|reject|decision)$~', $path)) return 'hr.leave.approve';
            if (str_contains($path, '/leave') && $method !== 'GET') return 'hr.leave.submit';
            return $method === 'GET' ? 'hr.view' : 'hr.manage';
        }

        if ($first === 'sales' || $first === 'pos') {
            if (preg_match('~/(approve|void|refund|reverse)$~', $path)) return 'sales.approve';
            if (str_contains($path, '/price-lists')) return $method === 'GET' ? 'sales.view' : 'sales.pricing.manage';
            if (preg_match('~/(dispatch|fulfil|fulfill|pick|deliver)$~', $path)) return 'sales.fulfill';
            return $method === 'GET' ? 'sales.view' : 'sales.create';
        }

        if (in_array($first, ['warehouse', 'logistics', 'dispatch', 'receiving'], true)) {
            if (str_contains($path, 'receive')) return 'warehouse.receive';
            if (str_contains($path, 'dispatch')) return 'warehouse.dispatch';
            if (str_contains($path, 'transfer')) return 'inventory.transfer';
            return $method === 'GET' ? 'warehouse.view' : 'warehouse.manage';
        }

        if (in_array($first, ['inventory', 'stock', 'warehouses'], true)) {
            if (preg_match('~/(adjustments|stock-counts|cycle-counts|counts)/[^/]+/approve$~', $path)) return 'inventory.adjust.approve';
            if (str_contains($path, 'transfer')) return 'inventory.transfer';
            if (str_contains($path, 'receive')) return 'inventory.receive';
            if (str_contains($path, 'replenish')) return 'inventory.replenishment.manage';
            return $method === 'GET' ? 'inventory.view' : 'inventory.manage';
        }

        if ($first === 'integrations' || $first === 'settings') return 'company.settings.manage';

        // Unclassified endpoints inside the company ERP route group are denied
        // rather than becoming an accidental permission bypass.
        return '__deny__';
    }

    private function requireSubmodulePermissions(Request $request): void
    {
        if ($request->isMethod('POST') && $request->path() === 'hr/leave') {
            // Leave submission has two legitimate authorisation paths; do not
            // impose a blanket CRUD-create requirement before the controller
            // can distinguish linked employees from HR staff.
            return;
        }

        foreach (CompanyModuleCatalog::viewPermissionsForRequest($request) as $viewPermission) {
            CompanyAuthorizer::requirePermission($request, $viewPermission);
        }

        $crudPermission = CompanyModuleCatalog::crudPermissionForRequest($request);
        if ($crudPermission !== null) {
            CompanyAuthorizer::requirePermission($request, $crudPermission);
        }
    }
    public function handle(Request $request, Closure $next): Response
    {
        app(\App\Services\LicenseEntitlementGuard::class)->assertRequestModuleAllowed($request);
        $routeName = (string) ($request->route()?->getName() ?? '');
        $permission = $this->permissionFor($request);
        if ($permission === null) {
            $this->requireSubmodulePermissions($request);
            return $next($request);
        }
        if ($permission === '__deny__') abort(403, 'This ERP route has not been mapped to a company permission.');
        if ($permission === '__audit_index__') {
            $scopes = array_map(static fn (string $scope): string => 'audit.view.' . $scope, CompanyModuleCatalog::auditScopes());
            abort_unless(CompanyAuthorizer::hasAnyPermission($request, $scopes), 403, 'No audit departments have been assigned to your role.');
        } else {
            CompanyAuthorizer::requirePermission($request, $permission);
        }
        // These controlled actions resolve the resource within the active
        // company/branch before checking the dedicated posting/approval
        // permission in their controller. Do not pre-empt that tenant-safe
        // lookup with a generic CRUD denial (which would leak existence via
        // inconsistent 403/404 responses).
        if (in_array($routeName, [
            'finance.journals.post',
            'payroll.approve',
            'inventory.movements.transfer',
            'inventory.transfers.dispatch',
            'inventory.transfers.receive',
            'inventory.replenishment.transfer',
        ], true)) {
            // Warehouse transfer lifecycle actions are governed by the
            // dedicated inventory.transfer grant and their controller-level
            // company/branch checks; do not require a second generic CRUD grant.
            return $next($request);
        }

        $crudPermission = CompanyModuleCatalog::crudPermissionForRequest($request);
        if ($crudPermission !== null) CompanyAuthorizer::requirePermission($request, $crudPermission);
        return $next($request);
    }
}
