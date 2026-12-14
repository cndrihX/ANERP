<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\LicenseClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class CommercialSetupWizardTest extends TestCase
{
    use RefreshDatabase;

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
        $this->publicKeyPath = $directory . '/commercial-setup-test-public.pem';
        File::put($this->publicKeyPath, $details['key']);
        Config::set('anerp.license_public_key_path', $this->publicKeyPath);
    }

    protected function tearDown(): void
    {
        File::delete($this->publicKeyPath);
        File::delete(storage_path('app/private/anerp-commercial-artifacts.json.enc'));
        parent::tearDown();
    }

    public function test_setup_wizard_rejects_unsigned_or_tampered_artifacts_before_creating_a_company(): void
    {
        $pair = $this->signedPair();
        $pair['license']['payload']['companyName'] = 'Altered';
        $response = $this->post('/setup', $this->formData($pair));

        $response->assertSessionHasErrors('artifacts');
        self::assertSame(0, Company::query()->count());
        self::assertSame(0, User::query()->count());
    }

    public function test_setup_initializes_a_live_company_owner_png_defaults_and_compiled_org_graph(): void
    {
        $pair = $this->signedPair();
        $response = $this->post('/setup', $this->formData($pair));

        $response->assertRedirect(route('installation.setup', ['completed' => 1]));
        $company = Company::query()->where('central_company_id', $pair['license']['payload']['companyId'])->first();
        self::assertNotNull($company);
        self::assertFalse((bool) $company->is_sandbox);
        self::assertSame('PG', $company->country);
        self::assertSame('PGK', $company->currency);
        $owner = User::query()->where('email', 'owner@sample.pg')->first();
        self::assertNotNull($owner);
        self::assertDatabaseHas('company_user', ['company_id' => $company->id, 'user_id' => $owner->id, 'role_code' => 'owner', 'is_active' => true]);

        $settings = json_decode((string) DB::table('company_system_settings')->where('company_id', $company->id)->value('settings'), true);
        self::assertSame(0.10, $settings['statutory']['gst']['rate']);
        self::assertTrue($settings['statutory']['irc_swt']['enabled']);
        self::assertTrue($settings['statutory']['superannuation']['enabled']);
        self::assertSame(7, $settings['statutory']['audit_retention']['retention_years']);
        self::assertSame('append_only', $settings['statutory']['audit_retention']['mode']);
        self::assertDatabaseHas('company_org_architectures', ['company_id' => $company->id]);
        self::assertDatabaseHas('company_org_architecture_versions', ['company_id' => $company->id, 'version_number' => 1]);

        $status = app(LicenseClient::class)->status(false);
        self::assertTrue($status['active']);
        self::assertTrue($status['commercialArtifact']);
        self::assertSame($pair['license']['payload']['companyId'], $status['claims']['companyId']);
    }

    private function formData(array $pair): array
    {
        return [
            'license_artifact' => UploadedFile::fake()->createWithContent('anerp-license.json', json_encode($pair['license'], JSON_THROW_ON_ERROR)),
            'blueprint_manifest' => UploadedFile::fake()->createWithContent('anerp-blueprint-manifest.json', json_encode($pair['manifest'], JSON_THROW_ON_ERROR)),
            'owner_name' => 'Sample Owner',
            'owner_email' => 'owner@sample.pg',
            'owner_password' => 'Strong-First-Boot-Password-2026',
            'owner_password_confirmation' => 'Strong-First-Boot-Password-2026',
            'irc_swt_confirmed' => '1',
            'superannuation_confirmed' => '1',
            'gst_confirmed' => '1',
            'audit_retention_confirmed' => '1',
            'audit_retention_years' => '7',
        ];
    }

    private function signedPair(): array
    {
        $companyId = '00000000-0000-4000-8000-000000000010';
        $proposalId = '00000000-0000-4000-8000-000000000020';
        $organization = [
            'nodes' => [
                ['id' => 'company', 'type' => 'company', 'label' => 'Sample PNG Company', 'data' => []],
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
                'proposalId' => $proposalId, 'companyId' => $companyId, 'companyName' => 'Sample PNG Company',
                'country' => 'PG', 'currency' => 'PGK', 'status' => 'active',
                'issuedAt' => now()->toIso8601String(), 'expiresAt' => now()->addYear()->toIso8601String(),
                'entitlements' => ['maxUsers' => 10, 'maxBranches' => 1, 'maxWarehouses' => 1, 'enabledModules' => ['sales']],
            ]),
            'manifest' => $this->signEnvelope('blueprint-manifest', [
                'manifestId' => '00000000-0000-4000-8000-000000000040',
                'proposalId' => $proposalId, 'companyId' => $companyId, 'companyName' => 'Sample PNG Company',
                'country' => 'PG', 'currency' => 'PGK', 'issuedAt' => now()->toIso8601String(),
                'blueprint' => $blueprint, 'organization' => $organization,
                'entitlements' => ['maxUsers' => 10, 'maxBranches' => 1, 'maxWarehouses' => 1, 'enabledModules' => ['sales']],
                'statutoryDefaults' => [
                    'ircSwt' => ['enabled' => true, 'authority' => 'Internal Revenue Commission', 'requiresConfiguration' => true],
                    'superannuation' => ['enabled' => true, 'employerRate' => 8.4, 'employeeRate' => 6, 'requiresReview' => true],
                    'gst' => ['enabled' => true, 'rate' => 0.10, 'currency' => 'PGK'],
                    'auditRetention' => ['enabled' => true, 'retentionYears' => null, 'mode' => 'append_only'],
                ],
            ]),
        ];
    }

    private function signEnvelope(string $kind, array $payload): array
    {
        $envelope = ['format' => 'anerp-signed-artifact', 'schemaVersion' => '1.0', 'kind' => $kind, 'algorithm' => 'RS256', 'keyId' => 'anerp-license-v1', 'payload' => $payload];
        openssl_sign($this->canonicalJson($envelope), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
        return $envelope + ['signature' => base64_encode($signature)];
    }

    private function canonicalJson(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) return '[' . implode(',', array_map(fn ($item) => $this->canonicalJson($item), $value)) . ']';
            ksort($value, SORT_STRING);
            return '{' . implode(',', array_map(fn ($key) =>
                json_encode((string) $key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                . ':' . $this->canonicalJson($value[$key]), array_keys($value))) . '}';
        }
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
