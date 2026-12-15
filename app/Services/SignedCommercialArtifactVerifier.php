<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;
use Throwable;

final class SignedCommercialArtifactVerifier
{
    private function canonicalJson(mixed $value): string
    {
        if ($value instanceof stdClass) {
            $members = get_object_vars($value);
            ksort($members, SORT_STRING);
            $parts = [];
            foreach ($members as $key => $item) {
                $parts[] = json_encode((string) $key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . $this->canonicalJson($item);
            }
            return '{' . implode(',', $parts) . '}';
        }

        if (is_array($value)) {
            if (array_is_list($value)) {
                return '[' . implode(',', array_map(fn ($item) => $this->canonicalJson($item), $value)) . ']';
            }
            ksort($value, SORT_STRING);
            $parts = [];
            foreach ($value as $key => $item) {
                $parts[] = json_encode((string) $key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                    . ':' . $this->canonicalJson($item);
            }
            return '{' . implode(',', $parts) . '}';
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function publicKey()
    {
        $path = (string) config('anerp.license_public_key_path');
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            $fallback = base_path('config/anerp-license-public-key.pem');
            $path = is_file($fallback) ? $fallback : '';
        }
        if ($path === '') {
            throw new RuntimeException('The ANERP commercial artifact public key is not installed.');
        }
        $key = openssl_pkey_get_public((string) file_get_contents($path));
        if ($key === false) throw new RuntimeException('The ANERP commercial artifact public key is unreadable.');
        return $key;
    }

    private function normaliseJsonValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $value = get_object_vars($value);
        }
        if (is_array($value)) {
            $normalised = [];
            foreach ($value as $key => $item) {
                $normalised[$key] = $this->normaliseJsonValue($item);
            }
            return $normalised;
        }
        return $value;
    }

    public function verifyEnvelope(array $envelope, string $expectedKind): array
    {
        $expectedKeyId = (string) config('anerp.license_key_id', 'anerp-license-v1');
        if (!in_array($expectedKeyId, ['anerp-license-v1', 'anerp-license-staging-v1'], true)) {
            throw new RuntimeException('The configured ANERP commercial artifact key ID is unsupported.');
        }

        if (($envelope['format'] ?? null) !== 'anerp-signed-artifact'
            || ($envelope['schemaVersion'] ?? null) !== '1.0'
            || ($envelope['kind'] ?? null) !== $expectedKind
            || ($envelope['algorithm'] ?? null) !== 'RS256'
            || ($envelope['keyId'] ?? null) !== $expectedKeyId
            || (!is_array($envelope['payload'] ?? null) && !(($envelope['payload'] ?? null) instanceof stdClass))
            || !is_string($envelope['signature'] ?? null)) {
            throw new RuntimeException("The {$expectedKind} artifact envelope is invalid or unsupported.");
        }

        $signed = $envelope;
        unset($signed['signature']);
        $signature = base64_decode($envelope['signature'], true);
        if ($signature === false || $signature === '') {
            throw new RuntimeException("The {$expectedKind} artifact signature encoding is invalid.");
        }

        $key = $this->publicKey();
        try {
            $verified = openssl_verify($this->canonicalJson($signed), $signature, $key, OPENSSL_ALGO_SHA256);
        } finally {
            openssl_free_key($key);
        }
        if ($verified !== 1) throw new RuntimeException("The {$expectedKind} artifact signature is invalid.");

        $payload = $this->normaliseJsonValue($envelope['payload']);
        if (!is_array($payload)) {
            throw new RuntimeException("The {$expectedKind} artifact payload must be a JSON object.");
        }
        return $payload;
    }

    public function verifyPair(array $licenseArtifact, array $blueprintManifest, bool $requireUnexpired = true): array
    {
        $license = $this->verifyEnvelope($licenseArtifact, 'license');
        $manifest = $this->verifyEnvelope($blueprintManifest, 'blueprint-manifest');

        $companyId = (string) ($license['companyId'] ?? '');
        $proposalId = (string) ($license['proposalId'] ?? '');
        $expiresAt = strtotime((string) ($license['expiresAt'] ?? ''));
        if (!Str::isUuid($companyId) || !Str::isUuid($proposalId)
            || $companyId !== (string) ($manifest['companyId'] ?? '')
            || $proposalId !== (string) ($manifest['proposalId'] ?? '')
            || $companyId === ''
            || ($license['country'] ?? null) !== 'PG'
            || ($manifest['country'] ?? null) !== 'PG'
            || ($license['currency'] ?? null) !== 'PGK'
            || ($manifest['currency'] ?? null) !== 'PGK'
            || ($license['status'] ?? null) !== 'active'
            || $expiresAt === false
            || ($requireUnexpired && $expiresAt <= time())) {
            throw new RuntimeException('The signed licence and blueprint manifest do not describe the same active PNG company entitlement.');
        }

        if (($license['companyName'] ?? null) !== ($manifest['companyName'] ?? null)
            || !is_array($license['entitlements'] ?? null)
            || !is_array($manifest['entitlements'] ?? null)
            || $this->canonicalJson($license['entitlements']) !== $this->canonicalJson($manifest['entitlements'])) {
            throw new RuntimeException('The signed licence and blueprint manifest do not contain matching company identity and entitlements.');
        }

        $blueprint = $manifest['blueprint'] ?? null;
        $organization = $manifest['organization'] ?? null;
        if (!is_array($blueprint) || !is_array($organization)
            || !is_array($organization['nodes'] ?? null)
            || !is_array($organization['edges'] ?? null)
            || ($blueprint['organization'] ?? null) !== $organization) {
            throw new RuntimeException('The signed blueprint manifest does not contain a matching editable PNG organization graph.');
        }

        $blueprintValidation = app(\App\Domain\Blueprint\IndustryBlueprintValidator::class)->validate($blueprint);
        if (!$blueprintValidation['valid']) {
            $message = $blueprintValidation['errors'][0]['message'] ?? 'The packaged industry blueprint failed validation.';
            throw new RuntimeException($message);
        }

        $statutory = $manifest['statutoryDefaults'] ?? null;
        if (!is_array($statutory)
            || !is_array($statutory['ircSwt'] ?? null)
            || !is_array($statutory['superannuation'] ?? null)
            || !is_array($statutory['gst'] ?? null)
            || !is_array($statutory['auditRetention'] ?? null)
            || ($statutory['ircSwt']['enabled'] ?? false) !== true
            || ($statutory['superannuation']['enabled'] ?? false) !== true
            || ($statutory['gst']['enabled'] ?? false) !== true
            || ($statutory['auditRetention']['enabled'] ?? false) !== true
            || (float) ($statutory['gst']['rate'] ?? 0) !== 0.10) {
            throw new RuntimeException('The signed manifest is missing PNG statutory defaults or the 10% GST baseline.');
        }

        return ['license' => $license, 'manifest' => $manifest];
    }

    public function discard(): void
    {
        File::delete($this->statePath());
    }

    private function statePath(): string
    {
        return storage_path('app/private/anerp-commercial-artifacts.json.enc');
    }

    public function apply(array $licenseArtifact, array $blueprintManifest): array
    {
        $verified = $this->verifyPair($licenseArtifact, $blueprintManifest);
        $fingerprint = app(LicenseClient::class)->installationFingerprint();
        $fingerprintDigest = hash('sha256', $fingerprint);

        // Preserve the installation identifier across first-boot retries. A
        // central registration may have succeeded even when the local tenant
        // transaction later failed; changing IDs would strand the subscription.
        if (is_file($this->statePath()) && is_readable($this->statePath())) {
            try {
                $existing = json_decode(Crypt::decryptString((string) file_get_contents($this->statePath())), true, 64, JSON_THROW_ON_ERROR);
            } catch (Throwable $exception) {
                throw new RuntimeException('An existing commercial installation state cannot be read safely.', 0, $exception);
            }
            $sameArtifacts = is_array($existing)
                && hash_equals((string) ($existing['licenseArtifact']['signature'] ?? ''), (string) ($licenseArtifact['signature'] ?? ''))
                && hash_equals((string) ($existing['blueprintManifest']['signature'] ?? ''), (string) ($blueprintManifest['signature'] ?? ''));
            if (!$sameArtifacts || !is_string($existing['installationId'] ?? null)
                || !is_string($existing['fingerprintDigest'] ?? null)
                || !hash_equals($existing['fingerprintDigest'], $fingerprintDigest)) {
                throw new RuntimeException('A different commercial licence or installation identity is already staged on this OVA. Contact ANERP support before replacing it.');
            }

            return [
                'companyId' => (string) $verified['license']['companyId'],
                'companyName' => (string) ($verified['license']['companyName'] ?? ''),
                'licenseId' => (string) ($verified['license']['licenseId'] ?? ''),
                'installationId' => $existing['installationId'],
            ];
        }

        $installationId = (string) Str::uuid();
        $state = [
            'licenseArtifact' => $licenseArtifact,
            'blueprintManifest' => $blueprintManifest,
            'installationId' => $installationId,
            'fingerprintDigest' => $fingerprintDigest,
            'appliedAt' => now()->toIso8601String(),
        ];

        $directory = dirname($this->statePath());
        File::ensureDirectoryExists($directory, 0700, true);
        $temporary = $this->statePath() . '.' . Str::uuid() . '.tmp';
        $encrypted = Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR));
        if (file_put_contents($temporary, $encrypted, LOCK_EX) === false) {
            throw new RuntimeException('Unable to persist the verified commercial artifacts.');
        }
        @chmod($temporary, 0600);
        if (!@rename($temporary, $this->statePath())) {
            @unlink($temporary);
            throw new RuntimeException('Unable to atomically apply the verified commercial artifacts.');
        }
        @chmod($this->statePath(), 0600);

        return [
            'companyId' => (string) $verified['license']['companyId'],
            'companyName' => (string) ($verified['license']['companyName'] ?? ''),
            'licenseId' => (string) ($verified['license']['licenseId'] ?? ''),
            'installationId' => $installationId,
        ];
    }

    public function status(): array
    {
        if (!is_file($this->statePath()) || !is_readable($this->statePath())) {
            return ['configured' => false];
        }

        try {
            $state = json_decode(Crypt::decryptString((string) file_get_contents($this->statePath())), true, 64, JSON_THROW_ON_ERROR);
            if (!is_array($state)
                || !is_array($state['licenseArtifact'] ?? null)
                || !is_array($state['blueprintManifest'] ?? null)
                || !is_string($state['installationId'] ?? null)
                || !is_string($state['fingerprintDigest'] ?? null)) {
                throw new RuntimeException('The locally applied commercial artifact state is malformed.');
            }

            $verified = $this->verifyPair($state['licenseArtifact'], $state['blueprintManifest'], false);
            $currentFingerprint = hash('sha256', app(LicenseClient::class)->installationFingerprint());
            if (!hash_equals($state['fingerprintDigest'], $currentFingerprint)) {
                throw new RuntimeException('This signed licence is bound to a different OVA installation identity.');
            }
            $license = $verified['license'];
            $issuedAt = strtotime((string) ($license['issuedAt'] ?? '')) ?: time();
            $expiresAt = strtotime((string) $license['expiresAt']);
            $claims = [
                'iss' => rtrim((string) config('anerp.license_url'), '/'),
                'aud' => 'anerp-ova',
                'sub' => (string) ($license['licenseId'] ?? ''),
                'companyId' => (string) $license['companyId'],
                'companyName' => (string) ($license['companyName'] ?? ''),
                'planCode' => 'commercial',
                'planName' => 'Commercial OVA Licence',
                'installationId' => $state['installationId'],
                'iat' => $issuedAt,
                'exp' => $expiresAt,
                'licenseExpiresAt' => (string) $license['expiresAt'],
                'entitlements' => $license['entitlements'] ?? [],
            ];

            return [
                'configured' => true,
                'active' => true,
                'reason' => null,
                'claims' => $claims,
                'offline' => true,
                'commercialArtifact' => true,
                'controlPolicy' => [],
                'offlineGraceRemainingHours' => null,
            ];
        } catch (Throwable $exception) {
            report($exception);
            return [
                'configured' => true,
                'active' => false,
                'reason' => $exception->getMessage(),
                'claims' => null,
                'offline' => true,
                'commercialArtifact' => true,
                'controlPolicy' => [],
                'offlineGraceRemainingHours' => 0,
            ];
        }
    }
}
