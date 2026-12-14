<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class LicenseClient
{
    private function endpoint(string $path): string
    {
        return rtrim((string) config('anerp.license_url'), '/') . '/api/licensing/' . ltrim($path, '/');
    }

    /**
     * Keep Preview Deployment Protection enabled. Only the isolated staging
     * key may use the Vercel automation bypass header; production issuer
     * requests never receive this credential.
     */
    private function licensingRequest(): PendingRequest
    {
        $request = Http::acceptJson()->timeout(20);

        if ((string) config('anerp.license_key_id', 'anerp-license-v1') === 'anerp-license-staging-v1') {
            $issuer = rtrim((string) config('anerp.license_url'), '/');
            $issuerParts = parse_url($issuer);
            if (
                ! is_array($issuerParts)
                || strtolower((string) ($issuerParts['scheme'] ?? '')) !== 'https'
                || strtolower((string) ($issuerParts['host'] ?? '')) !== 'anerp-web-git-feat-sandbox-session-lifecycle-casndrih.vercel.app'
            ) {
                throw new RuntimeException('The staging bypass credential is restricted to the designated ANERP Preview issuer URL.');
            }

            $secret = trim((string) config('anerp.license_protection_bypass_secret', ''));
            if (! preg_match('/^[A-Za-z0-9]{32}$/', $secret)) {
                throw new RuntimeException('The protected ANERP staging licensing issuer requires a valid 32-character Vercel automation bypass secret.');
            }

            $request = $request->withHeaders(['x-vercel-protection-bypass' => $secret]);
        }

        return $request;
    }

    private function statePath(): string
    {
        return storage_path('app/private/anerp-license.json.enc');
    }

    private function fingerprint(): string
    {
        // Prefer the guest VM UUID exposed by ESXi. It is stable across Docker
        // app containers but changes when an OVA is cloned as a new VM.
        $machineId = '';
        foreach (['/sys/class/dmi/id/product_uuid', '/etc/machine-id', '/var/lib/dbus/machine-id'] as $path) {
            if (is_readable($path)) {
                $machineId = trim((string) file_get_contents($path));
                if ($machineId !== '') break;
            }
        }

        // Some container runtimes hide DMI/machine-id. In that case persist one
        // random seed in the shared storage volume, not the per-container hostname.
        if ($machineId === '') {
            $directory = storage_path('app/private');
            if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
                throw new RuntimeException('Unable to create persistent installation identity storage.');
            }
            $seedPath = $directory . '/anerp-installation-seed';
            $machineId = is_file($seedPath) ? trim((string) file_get_contents($seedPath)) : '';
            if ($machineId === '') {
                $candidate = bin2hex(random_bytes(32));
                $temporary = $seedPath . '.' . Str::uuid() . '.tmp';
                if (file_put_contents($temporary, $candidate, LOCK_EX) === false) {
                    throw new RuntimeException('Unable to persist the installation identity.');
                }
                @chmod($temporary, 0600);
                if (!@rename($temporary, $seedPath)) {
                    @unlink($temporary);
                    $machineId = is_file($seedPath) ? trim((string) file_get_contents($seedPath)) : '';
                } else {
                    $machineId = $candidate;
                }
                if ($machineId === '') throw new RuntimeException('Unable to read the persistent installation identity.');
                @chmod($seedPath, 0600);
            }
        }

        return hash('sha256', implode('|', [
            $machineId,
            (string) config('app.key'),
            PHP_OS_FAMILY,
            php_uname('m'),
        ]));
    }
    public function installationFingerprint(): string
    {
        return $this->fingerprint();
    }

    private function normaliseControlPolicy(mixed $policy): array
    {
        if (!is_array($policy)) return [];

        $downloadUrl = is_string($policy['downloadUrl'] ?? null) ? trim($policy['downloadUrl']) : '';
        if ($downloadUrl !== '') {
            $parts = parse_url($downloadUrl);
            if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
                $downloadUrl = '';
            }
        }

        $sha256 = strtolower((string) ($policy['sha256'] ?? ''));
        if ($sha256 !== '' && !preg_match('/^[a-f0-9]{64}$/', $sha256)) $sha256 = '';

        return [
            'publishedAt' => substr((string) ($policy['publishedAt'] ?? ''), 0, 40),
            'updateChannel' => ($policy['updateChannel'] ?? '') === 'beta' ? 'beta' : 'stable',
            'latestVersion' => substr((string) ($policy['latestVersion'] ?? ''), 0, 60),
            'releaseNotes' => substr((string) ($policy['releaseNotes'] ?? ''), 0, 2000),
            'downloadUrl' => $downloadUrl,
            'sha256' => $sha256,
            'updateCheckIntervalHours' => max(1, min(168, (int) ($policy['updateCheckIntervalHours'] ?? 24))),
            'noticeEnabled' => (bool) ($policy['noticeEnabled'] ?? false),
            'noticeMessage' => substr((string) ($policy['noticeMessage'] ?? ''), 0, 600),
        ];
    }

    private function readState(): ?array
    {
        $path = $this->statePath();
        if (!is_file($path) || !is_readable($path)) return null;

        try {
            $json = Crypt::decryptString((string) file_get_contents($path));
            $state = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            return is_array($state) ? $state : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function writeState(array $state): void
    {
        $directory = dirname($this->statePath());
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create the private licence storage directory.');
        }

        $encrypted = Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR));
        $path = $this->statePath();
        $temporary = $path . '.' . Str::uuid() . '.tmp';

        if (file_put_contents($temporary, $encrypted, LOCK_EX) === false) {
            throw new RuntimeException('Unable to write the encrypted licence state.');
        }
        @chmod($temporary, 0600);
        if (!rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Unable to replace the encrypted licence state.');
        }
        @chmod($path, 0600);
    }

    public function terms(): array
    {
        $response = $this->licensingRequest()->get($this->endpoint('terms'));
        if (!$response->successful()) {
            throw new RuntimeException('The ANERP licensing server could not provide the current legal documents. HTTP ' . $response->status());
        }

        $data = $response->json();
        if (!is_array($data) || !is_array($data['documents'] ?? null)) {
            throw new RuntimeException('The licensing server returned an invalid legal documents response.');
        }

        return $data;
    }

    public function activate(string $licenseKey, string $acceptedBy, string $termsVersion, array $acceptedDocuments): array
    {
        $installationId = (string) Str::uuid();
        $fingerprint = $this->fingerprint();

        $response = $this->licensingRequest()->asJson()->timeout(30)->post($this->endpoint('activate'), [
            'licenseKey' => strtoupper(trim($licenseKey)),
            'installationId' => $installationId,
            'fingerprint' => $fingerprint,
            'serverVersion' => (string) app()->version(),
            'acceptedBy' => $acceptedBy,
            'termsVersion' => $termsVersion,
            'acceptedDocuments' => $acceptedDocuments,
        ]);

        if (!$response->successful()) {
            $message = (string) ($response->json('error') ?: 'Licence activation was declined.');
            throw new RuntimeException($message . ' (HTTP ' . $response->status() . ')');
        }

        $data = $response->json();
        if (!is_array($data) || empty($data['entitlementToken']) || empty($data['activationSecret'])) {
            throw new RuntimeException('The licensing server did not return a complete signed activation.');
        }

        $claims = $this->verifyToken((string) $data['entitlementToken'], $installationId);
        if (!$claims) {
            throw new RuntimeException('The signed licence entitlement could not be verified. Installation has not been authorised.');
        }

        $this->writeState([
            'licenseId' => (string) $claims['sub'],
            'installationId' => $installationId,
            'fingerprint' => $fingerprint,
            'activationSecret' => (string) $data['activationSecret'],
            'entitlementToken' => (string) $data['entitlementToken'],
            'lastValidatedAt' => now()->toIso8601String(),
            'companyId' => (string) ($claims['companyId'] ?? ''),
            'controlPolicy' => $this->normaliseControlPolicy($data['controlPolicy'] ?? null),
        ]);

        return $claims;
    }

    private function verifyToken(string $token, ?string $expectedInstallation = null): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) return null;

        $decode = static function (string $value): ?string {
            $value = strtr($value, '-_', '+/');
            $value .= str_repeat('=', (4 - strlen($value) % 4) % 4);
            $decoded = base64_decode($value, true);
            return $decoded === false ? null : $decoded;
        };

        $headerJson = $decode($parts[0]);
        $payloadJson = $decode($parts[1]);
        $signature = $decode($parts[2]);
        if ($headerJson === null || $payloadJson === null || $signature === null) return null;

        $header = json_decode($headerJson, true);
        $claims = json_decode($payloadJson, true);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256' ||
            ($header['kid'] ?? null) !== (string) config('anerp.license_key_id', 'anerp-license-v1')) return null;

        $keyPath = (string) config('anerp.license_public_key_path');
        $publicKey = is_file($keyPath) ? openssl_pkey_get_public((string) file_get_contents($keyPath)) : false;
        if ($publicKey === false) return null;

        $verified = openssl_verify($parts[0] . '.' . $parts[1], $signature, $publicKey, OPENSSL_ALGO_SHA256);
        openssl_free_key($publicKey);
        if ($verified !== 1) return null;

        $issuer = rtrim((string) config('anerp.license_url'), '/');
        if (($claims['iss'] ?? null) !== $issuer || ($claims['aud'] ?? null) !== 'anerp-ova') return null;
        if (!is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] <= time()) return null;
        if (!is_numeric($claims['iat'] ?? null) || (int) $claims['iat'] > time() + 300) return null;
        if (empty($claims['sub']) || empty($claims['companyId']) || empty($claims['installationId'])) return null;
        if ($expectedInstallation !== null && !hash_equals($expectedInstallation, (string) $claims['installationId'])) return null;
        $fingerprintDigest = hash('sha256', $this->fingerprint());
        if (empty($claims['fingerprintDigest']) || !hash_equals($fingerprintDigest, (string) $claims['fingerprintDigest'])) return null;
        if (empty($claims['licenseExpiresAt']) || strtotime((string) $claims['licenseExpiresAt']) <= time()) return null;

        return $claims;
    }

    /**
     * Fail closed when central licence validation has been unavailable longer
     * than the configured offline grace period. The signed entitlement must
     * still pass signature, expiry, audience and installation checks first.
     */
    private function offlineResult(array $state, array $claims, string $reason): array
    {
        $graceHours = max(0, min(720, (int) config('anerp.offline_grace_hours', 72)));
        $lastValidated = strtotime((string) ($state['lastValidatedAt'] ?? '')) ?: 0;
        $elapsed = $lastValidated > 0 ? max(0, time() - $lastValidated) : PHP_INT_MAX;
        $remainingSeconds = max(0, ($graceHours * 3600) - $elapsed);

        if ($graceHours === 0 || $lastValidated === 0 || $elapsed > ($graceHours * 3600)) {
            return [
                'active' => false,
                'reason' => 'The central licensing service has been unavailable beyond the configured offline grace period. Reconnect this OVA to the ANERP licensing service to revalidate the subscription.',
                'claims' => null,
                'offline' => true,
                'controlPolicy' => $state['controlPolicy'] ?? [],
                'offlineGraceRemainingHours' => 0,
            ];
        }

        return [
            'active' => true,
            'reason' => $reason,
            'claims' => $claims,
            'offline' => true,
            'controlPolicy' => $state['controlPolicy'] ?? [],
            'offlineGraceRemainingHours' => (int) ceil($remainingSeconds / 3600),
        ];
    }

    private function refresh(array $state, array $claims): array
    {
        try {
            $response = $this->licensingRequest()->asJson()->timeout(15)->post($this->endpoint('validate'), [
                'licenseId' => (string) $claims['sub'],
                'installationId' => (string) $state['installationId'],
                'fingerprint' => $this->fingerprint(),
                'activationSecret' => (string) $state['activationSecret'],
            ]);

            if (in_array($response->status(), [402, 403, 404], true)) {
                return ['active' => false, 'reason' => (string) ($response->json('error') ?: 'The central licensing service has locked this installation.'), 'claims' => null];
            }
            if (!$response->successful()) {
                return $this->offlineResult($state, $claims, 'Central validation is temporarily unavailable; the signed offline entitlement is within its configured grace period.');
            }

            $token = (string) $response->json('entitlementToken');
            $newClaims = $this->verifyToken($token, (string) $state['installationId']);
            if (!$newClaims) {
                return ['active' => false, 'reason' => 'The updated central entitlement signature is invalid.', 'claims' => null];
            }

            $state['entitlementToken'] = $token;
            $state['lastValidatedAt'] = now()->toIso8601String();
            $state['fingerprint'] = $this->fingerprint();
            $state['controlPolicy'] = $this->normaliseControlPolicy($response->json('controlPolicy'));
            $this->writeState($state);

            return ['active' => true, 'reason' => null, 'claims' => $newClaims, 'offline' => false, 'controlPolicy' => $state['controlPolicy']];
        } catch (ConnectionException) {
            return $this->offlineResult($state, $claims, 'The licensing server is unreachable; the signed offline entitlement is within its configured grace period.');
        } catch (Throwable $exception) {
            report($exception);
            return $this->offlineResult($state, $claims, 'Central validation could not complete; the signed offline entitlement is within its configured grace period.');
        }
    }

    public function status(bool $refreshIfDue = true): array
    {
        // A commercial first-boot installation is authorized entirely from its
        // signed offline artifacts. Invalid or copied artifacts fail closed and
        // do not fall back to a previously cached central activation token.
        $commercial = app(SignedCommercialArtifactVerifier::class)->status();
        if (($commercial['configured'] ?? false) === true) {
            unset($commercial['configured']);
            return $commercial;
        }

        $state = $this->readState();
        if (!$state || empty($state['entitlementToken']) || empty($state['installationId']) || empty($state['activationSecret'])) {
            return ['active' => false, 'reason' => 'ANERP has not been activated with a company subscription.', 'claims' => null];
        }

        $claims = $this->verifyToken((string) $state['entitlementToken'], (string) $state['installationId']);
        if (!$claims) {
            return ['active' => false, 'reason' => 'The signed entitlement is expired, invalid or does not match this installation.', 'claims' => null];
        }

        $graceHours = max(0, min(720, (int) config('anerp.offline_grace_hours', 72)));
        $lastValidatedTimestamp = strtotime((string) ($state['lastValidatedAt'] ?? '')) ?: 0;
        $offlineAgeSeconds = $lastValidatedTimestamp > 0 ? max(0, time() - $lastValidatedTimestamp) : PHP_INT_MAX;
        $graceExceeded = $graceHours === 0 || $lastValidatedTimestamp === 0 || $offlineAgeSeconds > ($graceHours * 3600);

        $defaultIntervalHours = max(1, (int) ceil(((int) config('anerp.validation_interval_seconds', 21600)) / 3600));
        $policyIntervalHours = max(1, min(168, (int) ($state['controlPolicy']['updateCheckIntervalHours'] ?? $defaultIntervalHours)));
        $interval = max(300, $policyIntervalHours * 3600);
        $lastValidated = strtotime((string) ($state['lastValidatedAt'] ?? '')) ?: 0;
        if ($refreshIfDue && (time() - $lastValidated >= $interval || $graceExceeded)) {
            $result = $this->refresh($state, $claims);
            if (!$result['active']) return $result;
            $claims = $result['claims'] ?? $claims;
            return [
                'active' => true,
                'reason' => $result['reason'] ?? null,
                'claims' => $claims,
                'offline' => (bool) ($result['offline'] ?? false),
                'controlPolicy' => $result['controlPolicy'] ?? $state['controlPolicy'] ?? [],
                'offlineGraceRemainingHours' => $result['offlineGraceRemainingHours'] ?? null,
            ];
        }

        if ($graceExceeded) {
            return $this->offlineResult($state, $claims, 'The central licensing service has been unavailable beyond the configured offline grace period.');
        }
        if (!$refreshIfDue && time() - $lastValidated >= $interval) {
            return $this->offlineResult($state, $claims, 'Central validation is overdue; the signed offline entitlement remains within its configured grace period.');
        }

        return ['active' => true, 'reason' => null, 'claims' => $claims, 'offline' => false, 'controlPolicy' => $state['controlPolicy'] ?? []];
    }

    /**
     * Return operator-safe licence diagnostics. Activation secrets, signed
     * entitlement tokens and device fingerprint material are never exposed.
     */
    public function diagnostics(): array
    {
        $state = $this->readState() ?? [];
        $status = $this->status(false);
        $claims = is_array($status['claims'] ?? null) ? $status['claims'] : [];
        $commercialArtifact = (bool) ($status['commercialArtifact'] ?? false);

        $intervalHours = max(1, min(168, (int) ($state['controlPolicy']['updateCheckIntervalHours'] ?? ceil(((int) config('anerp.validation_interval_seconds', 21600)) / 3600))));
        $lastValidatedAt = (string) ($state['lastValidatedAt'] ?? '');
        $lastValidatedTimestamp = $lastValidatedAt !== '' ? strtotime($lastValidatedAt) : false;
        $validationDue = $lastValidatedTimestamp === false || (time() - $lastValidatedTimestamp) >= ($intervalHours * 3600);

        $plan = $claims['planName'] ?? $claims['plan'] ?? $claims['tier'] ?? null;
        if (!is_string($plan) || trim($plan) === '') {
            $plan = null;
        }

        return [
            'active' => (bool) ($status['active'] ?? false),
            'installation_id' => isset($state['installationId']) ? (string) $state['installationId'] : (isset($claims['installationId']) ? (string) $claims['installationId'] : null),
            'license_id' => isset($state['licenseId']) ? (string) $state['licenseId'] : (isset($claims['sub']) ? (string) $claims['sub'] : null),
            'licensed_company_id' => isset($claims['companyId']) ? (string) $claims['companyId'] : (isset($state['companyId']) ? (string) $state['companyId'] : null),
            'licensed_company_name' => isset($claims['companyName']) && is_string($claims['companyName']) ? $claims['companyName'] : null,
            'subscription_plan' => $plan,
            'expires_at' => isset($claims['licenseExpiresAt']) ? (string) $claims['licenseExpiresAt'] : (isset($claims['exp']) && is_numeric($claims['exp']) ? date(DATE_ATOM, (int) $claims['exp']) : null),
            'last_successful_validation_at' => $lastValidatedAt !== '' ? $lastValidatedAt : null,
            'central_validation_due' => $validationDue,
            'central_validation_state' => $commercialArtifact
                ? (($status['active'] ?? false) ? 'Signed commercial licence and manifest verified offline' : 'Signed commercial artifact verification failed')
                : (!($status['active'] ?? false)
                    ? 'Offline grace exhausted; central revalidation required'
                    : (!empty($status['offline'])
                        ? 'Central validation unavailable; signed offline grace is active'
                        : ($validationDue ? 'Revalidation due' : 'Recently validated'))),
            'offline_grace_hours' => (int) config('anerp.offline_grace_hours', 72),
            'offline_grace_remaining_hours' => $commercialArtifact ? null : ($status['offlineGraceRemainingHours'] ?? max(0, (int) ceil((((int) config('anerp.offline_grace_hours', 72) * 3600) - max(0, time() - ($lastValidatedTimestamp ?: 0))) / 3600))),
            'reason' => isset($status['reason']) && is_string($status['reason']) ? $status['reason'] : null,
        ];
    }

    public function forceValidate(): array
    {
        $commercial = app(SignedCommercialArtifactVerifier::class)->status();
        if (($commercial['configured'] ?? false) === true) {
            unset($commercial['configured']);
            return $commercial;
        }

        $state = $this->readState();
        if (!$state || empty($state['entitlementToken'])) {
            return ['active' => false, 'reason' => 'This appliance has no activated licence.', 'claims' => null];
        }
        $claims = $this->verifyToken((string) $state['entitlementToken'], (string) $state['installationId']);
        if (!$claims) return ['active' => false, 'reason' => 'The cached entitlement has expired or failed signature verification.', 'claims' => null];

        $result = $this->refresh($state, $claims);
        if (!$result['active'] || ($result['offline'] ?? false)) {
            return ['active' => false, 'reason' => $result['reason'] ?? 'Online validation is required.', 'claims' => $result['claims'] ?? null];
        }

        return $result;
    }
}
