<?php

namespace App\Http\Middleware;

use App\Support\CompanyAuthorizer;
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
        // Let the tenant-scoped controller look up sensitive resources first;
        // foreign IDs must return 404 before a role denial can reveal existence.
        if (in_array($routeName, ['finance.journals.post', 'payroll.approve'], true)) {
            return $routeName === 'finance.journals.post' ? 'finance.view' : 'payroll.view';
        }
        $segments = trim($path, '/') === '' ? [] : explode('/', trim($path, '/'));
        $first = $segments[0] ?? '';

        // Utility pages are deliberately reachable while the licence is valid,
        // but are not assigned to an operational module.
        if (in_array($first, ['', 'dashboard', 'help', 'mfa', 'profile', 'account', 'notifications', 'logout', 'license'], true)) {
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

    public function handle(Request $request, Closure $next): Response
    {
        $permission = $this->permissionFor($request);
        if ($permission === null) return $next($request);
        if ($permission === '__deny__') abort(403, 'This ERP route has not been mapped to a company permission.');
        CompanyAuthorizer::requirePermission($request, $permission);
        return $next($request);
    }
}
