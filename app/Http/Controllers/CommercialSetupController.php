<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CompanyRlsContext;
use App\Models\Company;
use App\Models\User;
use App\Services\OrganizationArchitectureService;
use App\Services\SignedCommercialArtifactVerifier;
use App\Services\LicenseClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class CommercialSetupController extends Controller
{
    public function index(LicenseClient $licenseClient)
    {
        $configured = Company::query()->where('is_sandbox', false)->exists();
        $termsVersion = null;
        $termsDocuments = [];
        $termsError = null;
        if (!$configured) {
            try {
                $terms = $licenseClient->terms();
                $termsVersion = (string) ($terms['termsVersion'] ?? '');
                $termsDocuments = is_array($terms['documents'] ?? null) ? $terms['documents'] : [];
                $required = ['ova-eula', 'service-terms', 'privacy-policy'];
                $termsDocuments = array_values(array_filter($termsDocuments, static fn ($document): bool => is_array($document) && in_array($document['code'] ?? '', $required, true)));
                $found = array_column($termsDocuments, 'code');
                if ($termsVersion === '' || array_diff($required, $found)) {
                    throw new RuntimeException('The licensing service did not publish all required legal documents.');
                }
            } catch (Throwable $exception) {
                report($exception);
                $termsError = 'The current legal documents could not be retrieved from ANERP. Connect this OVA to the licensing service before first-boot setup.';
                $termsDocuments = [];
                $termsVersion = null;
            }
        }

        return view('setup.index', [
            'configured' => $configured,
            'completed' => request()->boolean('completed'),
            'termsVersion' => $termsVersion,
            'termsDocuments' => $termsDocuments,
            'termsError' => $termsError,
        ]);
    }

    public function store(Request $request, SignedCommercialArtifactVerifier $verifier, LicenseClient $licenseClient)
    {
        $data = $request->validate([
            'license_artifact' => ['required', 'file', 'max:2048'],
            'blueprint_manifest' => ['required', 'file', 'max:2048'],
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'string', 'min:12', 'confirmed'],
            'accepted_by' => ['required', 'string', 'min:2', 'max:160'],
            'terms_version' => ['required', 'string', 'regex:/^\\d{4}-\\d{2}-\\d{2}$/'],
            'accepted_documents' => ['required', 'array', 'size:3'],
            'accepted_documents.*' => ['required', 'string', 'regex:/^(ova-eula|service-terms|privacy-policy):\\d{4}-\\d{2}-\\d{2}$/'],
            'irc_swt_confirmed' => ['required', 'accepted'],
            'superannuation_confirmed' => ['required', 'accepted'],
            'gst_confirmed' => ['required', 'accepted'],
            'audit_retention_confirmed' => ['required', 'accepted'],
            'audit_retention_years' => ['required', 'integer', 'between:1,100'],
        ]);

        if (Company::query()->where('is_sandbox', false)->exists()) {
            throw ValidationException::withMessages(['installation' => 'A live company has already been initialized on this OVA.']);
        }

        try {
            $licenseObject = json_decode($data['license_artifact']->getContent(), false, 64, JSON_THROW_ON_ERROR);
            $manifestObject = json_decode($data['blueprint_manifest']->getContent(), false, 64, JSON_THROW_ON_ERROR);
            if (!$licenseObject instanceof \stdClass || !$manifestObject instanceof \stdClass) {
                throw new RuntimeException('Upload valid anerp-license.json and anerp-blueprint-manifest.json JSON objects.');
            }
            // Keep nested stdClass values intact until RS256 canonicalization so
            // an empty JSON object ({}) never turns into an empty array ([]).
            $licenseArtifact = (array) $licenseObject;
            $blueprintManifest = (array) $manifestObject;
            $verified = $verifier->verifyPair($licenseArtifact, $blueprintManifest);
        } catch (Throwable $exception) {
            throw ValidationException::withMessages(['artifacts' => $exception->getMessage()]);
        }

        $license = $verified['license'];
        $manifest = $verified['manifest'];
        $companyName = trim((string) ($license['companyName'] ?? ''));
        $centralCompanyId = (string) ($license['companyId'] ?? '');
        if ($companyName === '' || $centralCompanyId === '') {
            throw ValidationException::withMessages(['artifacts' => 'The signed commercial artefacts do not identify a company.']);
        }
        app(\App\Services\LicenseEntitlementGuard::class)->assertCapacity($license['entitlements'] ?? [], 'maxUsers', 1);

        try {
            // Stage the signed blueprint on this OVA and register its installation
            // centrally before creating the live tenant. A retry reuses the same
            // installation identity if the central response was lost or the
            // local database transaction must be repeated.
            $application = $verifier->apply($licenseArtifact, $blueprintManifest);
            $licenseClient->activateCommercialArtifact(
                $licenseArtifact,
                $blueprintManifest,
                (string) ($license['licenseId'] ?? ''),
                $centralCompanyId,
                (string) $application['installationId'],
                (string) $data['accepted_by'],
                (string) $data['terms_version'],
                array_values($data['accepted_documents']),
            );

            DB::transaction(function () use ($data, $license, $manifest, $companyName, $centralCompanyId): void {
                if (Company::query()->where('is_sandbox', false)->exists()) {
                    throw ValidationException::withMessages(['installation' => 'A live company has already been initialized on this OVA.']);
                }

                $company = Company::create([
                    'name' => $companyName,
                    'legal_name' => $companyName,
                    'central_company_id' => $centralCompanyId,
                    'country' => 'PG',
                    'currency' => 'PGK',
                    'timezone' => 'Pacific/Port_Moresby',
                    'is_active' => true,
                    'is_sandbox' => false,
                ]);
                $owner = User::create([
                    'name' => trim($data['owner_name']),
                    'email' => strtolower(trim($data['owner_email'])),
                    'password' => Hash::make($data['owner_password']),
                ]);
                DB::table('company_user')->insert([
                    'company_id' => $company->id,
                    'user_id' => $owner->id,
                    'role_code' => 'owner',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $graph = $manifest['organization'];
                foreach ($graph['nodes'] as &$node) {
                    if (($node['type'] ?? '') === 'company') {
                        $node['label'] = $companyName;
                        $node['data'] = is_array($node['data'] ?? null) ? $node['data'] : [];
                        $node['data']['name'] = $companyName;
                    }
                }
                unset($node);
                app(\App\Services\LicenseEntitlementGuard::class)->assertGraphWithinEntitlements($license['entitlements'] ?? [], $graph);

                app(CompanyRlsContext::class)->runForCompany(
                    (int) $company->id,
                    null,
                    function () use ($company, $owner, $graph, $manifest, $data): void {
                        $architecture = app(OrganizationArchitectureService::class);
                        $validation = $architecture->validateGraph((int) $company->id, $graph);
                        if (!$validation['valid']) {
                            $message = $validation['errors'][0]['message'] ?? 'The signed organization graph failed validation.';
                            throw ValidationException::withMessages(['blueprint_manifest' => $message]);
                        }

                        $state = $architecture->load((int) $company->id);
                        $saved = $architecture->saveDraft((int) $company->id, (int) $owner->id, (int) $state['revision'], $graph);
                        $architecture->publish((int) $company->id, (int) $owner->id, (int) $saved['revision'], $graph);

                        $statutory = $manifest['statutoryDefaults'];
                        $settings = [
                            'business' => [
                                'primary_profile' => in_array($manifest['blueprint']['industry'] ?? '', ['retail', 'distribution', 'manufacturing', 'mining'], true)
                                    ? $manifest['blueprint']['industry'] : 'services',
                                'profiles' => [in_array($manifest['blueprint']['industry'] ?? '', ['retail', 'distribution', 'manufacturing', 'mining'], true)
                                    ? $manifest['blueprint']['industry'] : 'services'],
                                'modules' => array_values(array_unique($manifest['entitlements']['enabledModules'] ?? $manifest['blueprint']['modules'] ?? [])),
                            ],
                            'statutory' => [
                                'country' => 'PG',
                                'authority' => 'Papua New Guinea',
                                'irc_swt' => [
                                    'enabled' => true,
                                    'authority' => 'Internal Revenue Commission',
                                    'table_version' => $statutory['ircSwt']['tableVersion'] ?? null,
                                    'rate' => $statutory['ircSwt']['rate'] ?? null,
                                    'requires_configuration' => (bool) ($statutory['ircSwt']['requiresConfiguration'] ?? true),
                                    'confirmed_at_setup' => true,
                                ],
                                'superannuation' => [
                                    'enabled' => true,
                                    'employer_rate' => $statutory['superannuation']['employerRate'] ?? null,
                                    'employee_rate' => $statutory['superannuation']['employeeRate'] ?? null,
                                    'fund_provider' => $statutory['superannuation']['fundProvider'] ?? null,
                                    'requires_review' => (bool) ($statutory['superannuation']['requiresReview'] ?? true),
                                    'confirmed_at_setup' => true,
                                ],
                                'gst' => [
                                    'enabled' => true,
                                    'rate' => 0.10,
                                    'currency' => 'PGK',
                                    'confirmed_at_setup' => true,
                                ],
                                'audit_retention' => [
                                    'enabled' => true,
                                    'retention_years' => (int) $data['audit_retention_years'],
                                    'mode' => 'append_only',
                                    'confirmed_at_setup' => true,
                                ],
                            ],
                            'commercial_installation' => [
                                'license_id' => (string) ($license['licenseId'] ?? ''),
                                'proposal_id' => (string) ($license['proposalId'] ?? ''),
                                'blueprint_code' => (string) ($manifest['blueprint']['blueprint_code'] ?? ''),
                                'manifest_id' => (string) ($manifest['manifestId'] ?? ''),
                                'configured_at' => now()->toIso8601String(),
                            ],
                        ];

                        DB::table('company_system_settings')->insert([
                            'company_id' => $company->id,
                            'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                            'created_by' => $owner->id,
                            'updated_by' => $owner->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    },
                    (int) $owner->id
                );
            });

        } catch (Throwable $exception) {
            // Keep the encrypted staged artefacts and pending central identity.
            // Re-uploading the same pair retries safely with the same installation ID.
            report($exception);
            throw ValidationException::withMessages(['installation' => $exception instanceof ValidationException
                ? $exception->getMessage()
                : 'The OVA setup could not be completed. The staged licence identity was retained so the same installation can be retried safely.']);
        }

        return redirect()->route('installation.setup', ['completed' => 1]);
    }
}
