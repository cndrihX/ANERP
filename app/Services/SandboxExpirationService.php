<?php

namespace App\Services;

use App\Http\Middleware\CompanyRlsContext;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class SandboxExpirationService
{
    /**
     * Revoke access to due, unpurchased sandboxes. The company and proposal
     * snapshots remain for retention/audit; destructive purge is separate.
     *
     * @return array{expired:int,skipped:int}
     */
    public function expireDue(int $limit = 100): array
    {
        $limit = max(1, min(1000, $limit));
        $ids = Company::query()
            ->sandboxes()
            ->whereNull('promoted_at')
            ->where('sandbox_status', 'active')
            ->whereNotNull('sandbox_expires_at')
            ->where('sandbox_expires_at', '<=', now())
            ->orderBy('sandbox_expires_at')
            ->limit($limit)
            ->pluck('id');

        $expired = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $result = DB::transaction(function () use ($id): string {
                $company = Company::query()->whereKey($id)->lockForUpdate()->first();
                if (!$company || !$company->isSandbox() || $company->sandbox_status !== 'active'
                    || !$company->sandbox_expires_at || $company->sandbox_expires_at->isFuture()) {
                    return 'skipped';
                }

                return app(CompanyRlsContext::class)->runForCompany(
                    (int) $company->id,
                    null,
                    function () use ($company): string {
                        $hasPaidInvoice = Schema::hasTable('license_invoices')
                            && DB::table('license_invoices')->where('company_id', $company->id)->where('status', 'paid')->exists();
                        $hasActiveLicense = Schema::hasTable('company_licenses')
                            && DB::table('company_licenses')->where('company_id', $company->id)
                                ->where('status', 'active')->where(function ($query): void {
                                    $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
                                })->exists();

                        if ($hasPaidInvoice || $hasActiveLicense) {
                            return 'skipped';
                        }

                        $company->forceFill([
                            'is_active' => false,
                            'sandbox_status' => 'expired',
                        ])->save();

                        DB::table('company_user')->where('company_id', $company->id)
                            ->update(['is_active' => false, 'updated_at' => now()]);

                        if (Schema::hasTable('company_user_sessions')) {
                            DB::table('company_user_sessions')->where('company_id', $company->id)
                                ->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
                        }

                        if (Schema::hasTable('company_invitations')) {
                            DB::table('company_invitations')->where('company_id', $company->id)
                                ->whereNull('accepted_at')->whereNull('revoked_at')
                                ->update(['revoked_at' => now(), 'updated_at' => now()]);
                        }

                        return 'expired';
                    }
                );
            }, 3);

            $result === 'expired' ? $expired++ : $skipped++;
        }

        return compact('expired', 'skipped');
    }
}
