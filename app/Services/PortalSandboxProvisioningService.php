<?php

namespace App\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class PortalSandboxProvisioningService
{
    public function __construct(private readonly SandboxProvisioningService $sandboxProvisioning)
    {
    }

    /**
     * Provision one preview from an authenticated portal request.
     *
     * Signature format:
     * HMAC-SHA256(secret, timestamp + "\\n" + requestId + "\\n" + hex(SHA256(rawBody)))
     * The request row and company provisioning commit atomically, so failed
     * provisioning does not consume an idempotency key.
     */
    public function provision(
        array $payload,
        string $rawBody,
        string $timestamp,
        string $requestId,
        string $signature
    ): array {
        $secret = (string) config('anerp.portal_provisioning_secret', '');
        if (strlen($secret) < 32) {
            abort(503, 'Portal provisioning is not configured.');
        }

        if (!ctype_digit($timestamp) || abs(now()->timestamp - (int) $timestamp) > 300) {
            abort(401, 'Portal provisioning timestamp is missing, invalid, or expired.');
        }

        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,127}$/', $requestId)) {
            abort(400, 'A valid unique portal request ID is required.');
        }

        $providedSignature = strtolower(trim(preg_replace('/^sha256=/i', '', $signature) ?? ''));
        $bodyHash = hash('sha256', $rawBody);
        $signedMessage = $timestamp . "\n" . $requestId . "\n" . $bodyHash;
        $expectedSignature = hash_hmac('sha256', $signedMessage, $secret);

        if ($providedSignature === '' || !hash_equals($expectedSignature, $providedSignature)) {
            abort(401, 'Portal provisioning signature is invalid.');
        }

        $portalSubject = trim((string) ($payload['portal_subject'] ?? ''));
        $portalCompanyRef = trim((string) ($payload['portal_company_ref'] ?? ''));
        if ($portalSubject === '' || $portalCompanyRef === '') {
            abort(422, 'Stable portal owner references are required.');
        }

        try {
            return DB::transaction(function () use (
                $payload,
                $portalSubject,
                $portalCompanyRef,
                $requestId,
                $timestamp,
                $bodyHash
            ): array {
                $requestRowId = DB::table('portal_provisioning_requests')->insertGetId([
                    'request_id' => $requestId,
                    'portal_subject' => $portalSubject,
                    'portal_company_ref' => $portalCompanyRef,
                    'payload_sha256' => $bodyHash,
                    'signed_at' => (int) $timestamp,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $result = $this->sandboxProvisioning->provision(
                    $payload,
                    $portalSubject,
                    $portalCompanyRef
                );

                DB::table('portal_provisioning_requests')
                    ->where('id', $requestRowId)
                    ->update([
                        'company_id' => (int) $result['company_id'],
                        'updated_at' => now(),
                    ]);

                return $result;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'This portal provisioning request ID has already been used.');
        }
    }
}
