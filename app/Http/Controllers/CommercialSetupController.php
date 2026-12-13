<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CompanyRlsContext;
use App\Models\Company;
use App\Models\User;
use App\Services\OrganizationArchitectureService;
use App\Services\SignedCommercialArtifactVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

final class CommercialSetupController extends Controller
{
    public function index()
    {
        $configured = Company::query()->where('is_sandbox', false)->exists();
        return view('setup.index', [
            'configured' => $configured,
            'completed' => request()->boolean('completed'),
        ]);
    }

    public function store(Request $request, SignedCommercialArtifactVerifier $verifier)
    {
        $data = $request->validate([
            'license_artifact' => ['required', 'file', 'max:2048'],
            'blueprint_manifest' => ['required', 'file', 'max:2048'],
            'owner_name' => ['required', 'string', 'max:160'],
            'owner_email' => ['required', 'email', 'max:255'],
            'owner_password' => ['required', 'string', 'min:12', 'confirmed'],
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

        $artifactsApplied = false;
        try {
            // Apply the offline entitlement first so a failed disk write cannot
            // leave a live company tenant without its verified licence state.
            $verifier->apply($licenseArtifact, $blueprintManifest);
            $artifactsApplied = true;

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
            if ($artifactsApplied) {
                $verifier->discard();
            }
            report($exception);
            throw ValidationException::withMessages(['installation' => $exception instanceof ValidationException
                ? $exception->getMessage()
                : 'The OVA setup could not be completed. No successful installation confirmation was recorded.']);
        }

        return redirect()->route('installation.setup', ['completed' => 1]);
    }
}
