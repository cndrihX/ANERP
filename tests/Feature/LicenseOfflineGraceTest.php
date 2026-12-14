<?php

namespace Tests\Feature;

use App\Services\LicenseClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class LicenseOfflineGraceTest extends TestCase
{
    private $privateKey;
    private string $publicKeyPath;
    private int $validationStatus = 503;

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        Config::set('anerp.license_url', 'https://licensing.example.test');
        Config::set('anerp.license_key_id', 'anerp-license-v1');
        Config::set('anerp.offline_grace_hours', 72);
        $directory = storage_path('framework/testing');
        File::ensureDirectoryExists($directory);
        $this->publicKeyPath = $directory . '/anerp-license-offline-test-public.pem';
        $this->privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        self::assertNotFalse($this->privateKey);
        $details = openssl_pkey_get_details($this->privateKey);
        self::assertIsArray($details);
        File::put($this->publicKeyPath, $details['key']);
        Config::set('anerp.license_public_key_path', $this->publicKeyPath);
        File::deleteDirectory(storage_path('app/private'));

        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '/api/licensing/terms')) {
                return Http::response([
                    'termsVersion' => '2026-12-15',
                    'required' => ['ova-eula', 'service-terms', 'privacy-policy'],
                    'documents' => [],
                ], 200);
            }

            if (str_ends_with($request->url(), '/api/licensing/activate')) {
                $payload = $request->data();
                $claims = [
                    'iss' => rtrim((string) config('anerp.license_url'), '/'),
                    'aud' => 'anerp-ova',
                    'sub' => 'ANERP-OFFLINE-GRACE-TEST',
                    'companyId' => 'ANERP-QA-COMPANY',
                    'companyName' => 'ANERP QA Test Company',
                    'installationId' => (string) $payload['installationId'],
                    'fingerprintDigest' => hash('sha256', (string) $payload['fingerprint']),
                    'iat' => time(),
                    'exp' => time() + (365 * 86400),
                    'licenseExpiresAt' => now()->addYear()->toIso8601String(),
                ];

                return Http::response([
                    'entitlementToken' => $this->signedToken($claims),
                    'activationSecret' => 'qa-only-activation-secret',
                    'controlPolicy' => ['updateCheckIntervalHours' => 1],
                ], 200);
            }

            if (str_ends_with($request->url(), '/api/licensing/validate')) {
                if ($this->validationStatus === 200) {
                    $payload = $request->data();
                    $claims = [
                        'iss' => rtrim((string) config('anerp.license_url'), '/'),
                        'aud' => 'anerp-ova',
                        'sub' => 'ANERP-OFFLINE-GRACE-TEST',
                        'companyId' => 'ANERP-QA-COMPANY',
                        'companyName' => 'ANERP QA Test Company',
                        'installationId' => (string) $payload['installationId'],
                        'fingerprintDigest' => hash('sha256', (string) $payload['fingerprint']),
                        'iat' => time(),
                        'exp' => time() + (365 * 86400),
                        'licenseExpiresAt' => now()->addYear()->toIso8601String(),
                    ];
                    return Http::response([
                        'entitlementToken' => $this->signedToken($claims),
                        'controlPolicy' => ['updateCheckIntervalHours' => 1],
                    ], 200);
                }
                return Http::response(['error' => 'Temporarily unavailable'], 503);
            }

            return Http::response(['error' => 'Not found'], 404);
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('app/private'));
        File::delete($this->publicKeyPath);
        parent::tearDown();
    }

    public function test_staging_issuer_requests_include_the_vercel_protection_bypass_header(): void
    {
        $secret = str_repeat('A', 32);
        Config::set('anerp.license_key_id', 'anerp-license-staging-v1');
        Config::set('anerp.license_url', 'https://anerp-web-git-feat-sandbox-session-lifecycle-casndrih.vercel.app');
        Config::set('anerp.license_protection_bypass_secret', $secret);

        $terms = (new LicenseClient())->terms();

        self::assertSame('2026-12-15', $terms['termsVersion']);
        Http::assertSent(fn (Request $request): bool =>
            str_ends_with($request->url(), '/api/licensing/terms')
            && $request->hasHeader('x-vercel-protection-bypass', $secret)
        );
    }

    public function test_staging_issuer_fails_closed_when_the_bypass_secret_is_missing(): void
    {
        Config::set('anerp.license_key_id', 'anerp-license-staging-v1');
        Config::set('anerp.license_url', 'https://anerp-web-git-feat-sandbox-session-lifecycle-casndrih.vercel.app');
        Config::set('anerp.license_protection_bypass_secret', '');

        try {
            (new LicenseClient())->terms();
            self::fail('The protected staging issuer must not be contacted without its bypass secret.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('requires a valid 32-character', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_staging_bypass_secret_is_not_sent_to_an_unapproved_issuer_host(): void
    {
        Config::set('anerp.license_key_id', 'anerp-license-staging-v1');
        Config::set('anerp.license_protection_bypass_secret', str_repeat('C', 32));

        try {
            (new LicenseClient())->terms();
            self::fail('The staging bypass secret must never be sent to an unapproved issuer host.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('restricted to the designated ANERP Preview issuer URL', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_production_issuer_never_receives_the_staging_bypass_header(): void
    {
        $secret = str_repeat('B', 32);
        Config::set('anerp.license_key_id', 'anerp-license-v1');
        Config::set('anerp.license_protection_bypass_secret', $secret);

        (new LicenseClient())->terms();

        Http::assertSent(fn (Request $request): bool =>
            str_ends_with($request->url(), '/api/licensing/terms')
            && ! $request->hasHeader('x-vercel-protection-bypass')
        );
    }

    public function test_signed_entitlement_remains_active_within_the_configured_offline_grace(): void
    {
        $client = $this->activateClient();
        $this->setLastValidationAge(71);

        $status = $client->status();

        self::assertTrue($status['active']);
        self::assertTrue($status['offline']);
        self::assertStringContainsString('grace period', $status['reason']);
        self::assertGreaterThan(0, $status['offlineGraceRemainingHours']);
    }

    public function test_signed_entitlement_is_rejected_after_offline_grace_expires(): void
    {
        $client = $this->activateClient();
        $this->setLastValidationAge(73);

        $status = $client->status();

        self::assertFalse($status['active']);
        self::assertTrue($status['offline']);
        self::assertNull($status['claims']);
        self::assertStringContainsString('beyond the configured offline grace period', $status['reason']);
    }

    public function test_online_validation_can_recover_an_appliance_after_offline_grace_expires(): void
    {
        $client = $this->activateClient();
        $this->setLastValidationAge(73);
        $this->validationStatus = 200;

        $status = $client->status();

        self::assertTrue($status['active']);
        self::assertFalse($status['offline']);
        self::assertNull($status['reason']);
    }

    public function test_status_without_network_refresh_still_enforces_offline_grace_limit(): void
    {
        $client = $this->activateClient();
        $this->setLastValidationAge(73);

        $status = $client->status(false);

        self::assertFalse($status['active']);
        self::assertNull($status['claims']);
    }

    public function test_entitlement_is_rejected_when_the_configured_key_id_changes(): void
    {
        $client = $this->activateClient();
        Config::set('anerp.license_key_id', 'anerp-license-staging-v1');

        $status = $client->status(false);

        self::assertFalse($status['active']);
        self::assertNull($status['claims']);
    }

    private function activateClient(): LicenseClient
    {
        $client = new LicenseClient();
        $client->activate('ANERP-OFFLINE-GRACE-QA-KEY', 'ANERP QA Test Operator', '2026-12-09', ['terms' => true]);
        return $client;
    }

    private function setLastValidationAge(int $hours): void
    {
        $path = storage_path('app/private/anerp-license.json.enc');
        $state = json_decode(Crypt::decryptString(File::get($path)), true, 32, JSON_THROW_ON_ERROR);
        $state['lastValidatedAt'] = now()->subHours($hours)->toIso8601String();
        File::put($path, Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR)));
    }

    private function signedToken(array $claims): string
    {
        $encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $header = $encode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
            'kid' => (string) config('anerp.license_key_id', 'anerp-license-v1'),
        ], JSON_THROW_ON_ERROR));
        $payload = $encode(json_encode($claims, JSON_THROW_ON_ERROR));
        $input = $header . '.' . $payload;
        self::assertTrue(openssl_sign($input, $signature, $this->privateKey, OPENSSL_ALGO_SHA256));
        return $input . '.' . $encode($signature);
    }
}
