<?php

namespace App\Http\Middleware;

use App\Services\LicenseClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLicenseActive
{
    public function __construct(private readonly LicenseClient $license)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Existing application feature tests use synthetic local tenants. This
        // opt-in is honored only by APP_ENV=testing; production always validates.
        if (app()->environment('testing') && config('anerp.skip_license_check_in_tests', false)) {
            return $next($request);
        }

        $status = $this->license->status();
        if (!$status['active'] || !is_array($status['claims'] ?? null)) {
            $reason = $status['reason'] ?? 'This ANERP company subscription is inactive.';
            if ($request->expectsJson()) {
                return response()->json(['message' => 'ANERP company subscription inactive.', 'reason' => $reason], 402);
            }

            return redirect()->route('license.renewal')->with('license_error', $reason);
        }

        $claims = $status['claims'];
        $request->attributes->set('anerpControlPolicy', is_array($status['controlPolicy'] ?? null) ? $status['controlPolicy'] : []);
        $company = $request->attributes->get('activeCompany');
        if (!$company || !hash_equals((string) ($company->central_company_id ?? ''), (string) $claims['companyId'])) {
            abort(403, 'This installation is licensed to a different company. Select the licensed company or contact ANERP support.');
        }

        // A company entitlement covers every operating location. Staff branch
        // access is governed only by their local company membership.
        $request->attributes->set('anerpLicense', $claims);
        $request->attributes->set('anerpCommercialLicense', (bool) ($status['commercialArtifact'] ?? false));

        return $next($request);
    }
}
