<?php

namespace App\Http\Controllers;

use App\Services\PortalSandboxProvisioningService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PortalSandboxProvisioningController
{
    public function store(Request $request, PortalSandboxProvisioningService $service): JsonResponse
    {
        $payload = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:191'],
            'slug' => ['nullable', 'string', 'max:180'],
            'ttl_days' => ['nullable', 'integer', 'min:1', 'max:30'],
            'admin_name' => ['nullable', 'string', 'max:191'],
            'portal_subject' => ['required', 'string', 'max:191'],
            'portal_company_ref' => ['required', 'string', 'max:191'],
            'graph' => ['nullable', 'array'],
        ]);

        $result = $service->provision(
            $payload,
            $request->getContent(),
            (string) $request->header('X-ANERP-Timestamp', ''),
            (string) $request->header('X-ANERP-Request-Id', ''),
            (string) $request->header('X-ANERP-Signature', '')
        );

        // Initial credentials are returned exactly once on a successful,
        // uniquely signed provisioning request.
        return response()->json([
            'provisioned' => true,
            'sandbox' => $result,
        ], 201);
    }
}
