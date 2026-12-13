<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Supplies transaction/session-local tenant context to PostgreSQL RLS policies.
 * Laravel authorization remains authoritative; non-PostgreSQL drivers are no-op.
 */
final class CompanyRlsContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'pgsql' || !$request->user()) {
            return $next($request);
        }

        // company_user and companies are intentionally outside RLS so this
        // bootstrap lookup can establish the tenant before scoped queries run.
        $memberships = DB::table('company_user')
            ->join('companies', 'companies.id', '=', 'company_user.company_id')
            ->where('company_user.user_id', $request->user()->id)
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

        if (!$membership) {
            return $next($request);
        }

        $connection->selectOne(
            "SELECT set_config('anerp.company_id', ?, false)",
            [(string) $membership->company_id]
        );
        $connection->selectOne(
            "SELECT set_config('anerp.branch_id', ?, false)",
            [$membership->branch_id === null ? '' : (string) $membership->branch_id]
        );

        try {
            return $next($request);
        } finally {
            // A pooled/reused connection must never inherit the prior request's
            // tenant. Empty GUCs make every company policy fail closed.
            $connection->selectOne("SELECT set_config('anerp.company_id', '', false)");
            $connection->selectOne("SELECT set_config('anerp.branch_id', '', false)");
        }
    }
}
