<?php

namespace Tests\Feature;

use App\Services\SignedCommercialArtifactVerifier;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

final class SignedCommercialArtifactVerifierTest extends TestCase
{
    private $privateKey;
    private string $publicKeyPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        self::assertNotFalse($this->privateKey);
        $details = openssl_pkey_get_details($this->privateKey);
        self::assertIsArray($details);
        $directory = storage_path('framework/testing');
        File::ensureDirectoryExists($directory);
        $this->publicKeyPath = $directory . '/commercial-artifact-test-public.pem';
        File::put($this->publicKeyPath, $details['key']);
        Config::set('anerp.license_public_key_path', $this->publicKeyPath);
        Config::set('anerp.license_key_id', 'anerp-license-v1');
    }

    protected function tearDown(): void
    {
        File::delete($this->publicKeyPath);
        File::delete(storage_path('app/private/anerp-commercial-artifacts.json.enc'));
        parent::tearDown();
    }

    public function test_ova_container_uses_the_packaged_public_key_path_for_offline_artifact_verification(): void
    {
        $configurationSource = (string) file_get_contents(base_path('config/anerp.php'));

        self::assertStringContainsString(
            "env('ANERP_LICENSE_PUBLIC_KEY', base_path('config/anerp-license-public-key.pem'))",
            $configurationSource,
        );
        self::assertStringContainsString(
            "env('ANERP_LICENSE_KEY_ID', 'anerp-license-v1')",
            $configurationSource,
        );
    }

    public function test_two_signed_artifacts_are_verified_as_one_png_company_entitlement(): void
    {
        $pair = $this->validPair();
        $verified = app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);
        self::assertSame($pair['license']['payload']['companyId'], $verified['license']['companyId']);
        self::assertSame($pair['manifest']['payload']['blueprint']['blueprint_code'], $verified['manifest']['blueprint']['blueprint_code']);
    }


    public function test_configured_staging_key_id_is_accepted_for_the_isolated_staging_public_key(): void
    {
        Config::set('anerp.license_key_id', 'anerp-license-staging-v1');
        $pair = $this->validPair();

        $verified = app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);

        self::assertSame('anerp-license-staging-v1', $pair['license']['keyId']);
        self::assertSame($pair['license']['payload']['companyId'], $verified['license']['companyId']);
    }

    public function test_artifact_with_the_other_environment_key_id_is_rejected(): void
    {
        $pair = $this->validPair();
        $stagingEnvelope = $this->signEnvelope(
            'license',
            $pair['license']['payload'],
            'anerp-license-staging-v1',
        );

        $this->expectException(RuntimeException::class);
        app(SignedCommercialArtifactVerifier::class)->verifyEnvelope($stagingEnvelope, 'license');
    }

    public function test_empty_json_objects_are_canonicalized_as_objects_before_payload_normalization(): void
    {
        $payload = [
            'licenseId' => '00000000-0000-4000-8000-000000000030',
            'companyId' => '00000000-0000-4000-8000-000000000010',
            'metadata' => new \stdClass(),
        ];
        $envelope = $this->signEnvelope('license', $payload);
        $verified = app(SignedCommercialArtifactVerifier::class)->verifyEnvelope($envelope, 'license');

        self::assertSame([], $verified['metadata']);
    }

    public function test_tampered_license_payload_is_rejected(): void
    {
        $pair = $this->validPair();
        $pair['license']['payload']['companyName'] = 'Tampered Company';
        $this->expectException(RuntimeException::class);
        app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);
    }

    public function test_license_and_manifest_from_different_companies_are_rejected(): void
    {
        $pair = $this->validPair();
        $pair['manifest']['payload']['companyId'] = '00000000-0000-4000-8000-000000000001';
        $pair['manifest'] = $this->signEnvelope('blueprint-manifest', $pair['manifest']['payload']);
        $this->expectException(RuntimeException::class);
        app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);
    }

    public function test_mismatched_signed_manifest_entitlements_are_rejected(): void
    {
        $pair = $this->validPair();
        $payload = $pair['manifest']['payload'];
        $payload['entitlements']['maxUsers'] = 99;
        $pair['manifest'] = $this->signEnvelope('blueprint-manifest', $payload);

        $this->expectException(RuntimeException::class);
        app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);
    }

    public function test_expired_commercial_license_is_rejected(): void
    {
        $pair = $this->validPair();
        $pair['license']['payload']['expiresAt'] = now()->subDay()->toIso8601String();
        $pair['license'] = $this->signEnvelope('license', $pair['license']['payload']);
        $this->expectException(RuntimeException::class);
        app(SignedCommercialArtifactVerifier::class)->verifyPair($pair['license'], $pair['manifest']);
    }

    private function validPair(): array
    {
        $companyId = '00000000-0000-4000-8000-000000000010';
        $proposalId = '00000000-0000-4000-8000-000000000020';
        $organization = [
            'nodes' => [
                ['id' => 'company', 'type' => 'company', 'label' => 'Test Company', 'data' => []],
                ['id' => 'hq', 'type' => 'headquarters', 'label' => 'Headquarters', 'data' => ['code' => 'HQ', 'name' => 'Headquarters']],
            ],
            'edges' => [['id' => 'company-hq', 'source' => 'company', 'target' => 'hq', 'type' => 'CONTAINS']],
        ];
        $blueprint = [
            'schema_version' => '1.0', 'blueprint_code' => 'RETAIL_SMALL', 'name' => 'Retail Small',
            'industry' => 'retail', 'company_size' => 'small', 'country' => 'PG',
            'modules' => ['sales','inventory'], 'organization' => $organization,
        ];
        return [
            'license' => $this->signEnvelope('license', [
                'licenseId' => '00000000-0000-4000-8000-000000000030',
                'proposalId' => $proposalId, 'companyId' => $companyId, 'companyName' => 'Test Company',
                'country' => 'PG', 'currency' => 'PGK', 'status' => 'active',
                'issuedAt' => now()->toIso8601String(), 'expiresAt' => now()->addYear()->toIso8601String(),
                'entitlements' => ['maxUsers' => 10, 'maxBranches' => 1, 'maxWarehouses' => 1, 'enabledModules' => ['sales']],
            ]),
            'manifest' => $this->signEnvelope('blueprint-manifest', [
                'manifestId' => '00000000-0000-4000-8000-000000000040',
                'proposalId' => $proposalId, 'companyId' => $companyId, 'companyName' => 'Test Company',
                'country' => 'PG', 'currency' => 'PGK', 'issuedAt' => now()->toIso8601String(),
                'blueprint' => $blueprint, 'organization' => $organization,
                'entitlements' => ['maxUsers' => 10, 'maxBranches' => 1, 'maxWarehouses' => 1, 'enabledModules' => ['sales']],
                'statutoryDefaults' => [
                    'ircSwt' => ['enabled' => true, 'authority' => 'Internal Revenue Commission', 'requiresConfiguration' => true],
                    'superannuation' => ['enabled' => true, 'employerRate' => null, 'employeeRate' => null, 'requiresReview' => true],
                    'gst' => ['enabled' => true, 'rate' => 0.10, 'currency' => 'PGK'],
                    'auditRetention' => ['enabled' => true, 'retentionYears' => null, 'mode' => 'append_only'],
                ],
            ]),
        ];
    }

    private function signEnvelope(string $kind, array $payload, ?string $keyId = null): array
    {
        $envelope = ['format' => 'anerp-signed-artifact', 'schemaVersion' => '1.0', 'kind' => $kind, 'algorithm' => 'RS256', 'keyId' => $keyId ?? (string) config('anerp.license_key_id', 'anerp-license-v1'), 'payload' => $payload];
        openssl_sign($this->canonicalJson($envelope), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        return $envelope + ['signature' => base64_encode($signature)];
    }

    private function canonicalJson(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) return '[' . implode(',', array_map(fn ($item) => $this->canonicalJson($item), $value)) . ']';
            ksort($value, SORT_STRING);
            return '{' . implode(',', array_map(fn ($key) =>
                json_encode((string)$key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                . ':' . $this->canonicalJson($value[$key]), array_keys($value))) . '}';
        }
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
