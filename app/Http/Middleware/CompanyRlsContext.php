<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Supplies authenticated user and selected tenant context to PostgreSQL RLS.
 * Laravel authorization remains authoritative; non-PostgreSQL drivers are no-op.
 */
final class CompanyRlsContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $connection = DB::connection();
        $user = $request->user();

        if ($connection->getDriverName() !== 'pgsql' || !$user) {
            return $next($request);
        }

        $this->setContext((int) $user->id, null, null);
        try {
            // companies and company_user are deliberate bootstrap-table
            // exemptions from RLS: an authenticated user must discover active
            // memberships before a company GUC is available, and the company
            // directory is needed to resolve tenant selection/invitations.
            // This lookup is still constrained to this user, active membership
            // and active company. EnsureCompanyAccess and CompanyAuthorizer
            // remain authoritative; tenant RLS scopes ERP tables after this
            // selected company/branch context has been installed.
            $memberships = DB::table('company_user')
                ->join('companies', 'companies.id', '=', 'company_user.company_id')
                ->where('company_user.user_id', $user->id)
                ->where('company_user.is_active', true)
                ->where('companies.is_active', true)
                ->get([
                    'company_user.company_id',
                    'company_user.branch_id',
                ]);

            $selectedCompanyId = (int) $request->session()->get('active_company_id', 0);
            $membership = $selectedCompanyId > 0
                ? $memberships->firstWhere('company_id', $selectedCompanyId)
                : ($memberships->count() === 1 ? $memberships->first() : null);

            if ($membership) {
                $this->setContext(
                    (int) $user->id,
                    (int) $membership->company_id,
                    $membership->branch_id === null ? null : (int) $membership->branch_id
                );
            }

            return $next($request);
        } finally {
            $this->clearContext();
        }
    }

    /**
     * Run tenant-aware work from a queue/console process on the current DB
     * connection. Call this around a single tenant's unit of work; do not
     * reuse the connection between tenants without clearing context.
     */
    public function runForCompany(
        int $companyId,
        ?int $branchId,
        callable $callback,
        ?int $userId = null
    ): mixed {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return $callback();
        }

        $this->setContext($userId, $companyId, $branchId);
        try {
            return $callback();
        } finally {
            $this->clearContext();
        }
    }

    private function setContext(?int $userId, ?int $companyId, ?int $branchId): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') return;

        $connection->selectOne("SELECT set_config('anerp.user_id', ?, false)", [
            $userId === null ? '' : (string) $userId,
        ]);
        $connection->selectOne("SELECT set_config('anerp.company_id', ?, false)", [
            $companyId === null ? '' : (string) $companyId,
        ]);
        $connection->selectOne("SELECT set_config('anerp.branch_id', ?, false)", [
            $branchId === null ? '' : (string) $branchId,
        ]);
    }

    private function clearContext(): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql') return;

        $connection->selectOne("SELECT set_config('anerp.user_id', '', false)");
        $connection->selectOne("SELECT set_config('anerp.company_id', '', false)");
        $connection->selectOne("SELECT set_config('anerp.branch_id', '', false)");
    }
}
